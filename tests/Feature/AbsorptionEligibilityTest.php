<?php

namespace Tests\Feature;

use App\Models\AbsorptionEligibility;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\FieldOffice;
use App\Models\User;
use App\Services\Reports\MonthlyFigures;
use App\Services\Reports\ReportContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Only first-time entrants who used a CSC-issued eligibility are absorbed, and PSED keeps that list.
 */
class AbsorptionEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private FieldOffice $office;

    private User $psed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = FieldOffice::factory()->create();
        $this->psed = User::factory()->admin()->create();
    }

    private function absorbed(string $eligibility, array $state = []): Appointment
    {
        return Appointment::factory()->firstTime()->state($state + [
            'field_office_id' => $this->office->id,
            'eligibility_type' => $eligibility,
            'csc_action' => 'Approved',
            'action_date' => '2026-10-10',
        ])->create();
    }

    private function countedInOctober(): int
    {
        return Appointment::firstTimeApprovedBetween(CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'))->count();
    }

    public function test_the_csc_issued_eligibilities_count_by_default_and_others_do_not(): void
    {
        $this->absorbed('CS Professional');
        $this->absorbed('Barangay Official Eligibility (BOE)');
        $this->absorbed('RA 1080 (Nurse)');
        $this->absorbed("Driver's License");

        $this->assertSame(2, $this->countedInOctober());
    }

    public function test_the_ipmr_counts_follow_the_same_rule(): void
    {
        $this->absorbed('CS Professional', ['sex' => 'M']);
        $this->absorbed('RA 1080 (Nurse)', ['sex' => 'F']);

        $f = MonthlyFigures::compute(new ReportContext($this->office, 2026, 10), [10])[10];

        $this->assertSame(1, $f['first_time_male']);
        $this->assertSame(0, $f['first_time_female']);
    }

    public function test_psed_can_change_which_eligibilities_count(): void
    {
        $this->absorbed('CS Professional');
        $this->absorbed('RA 1080 (Nurse)');

        $this->actingAs($this->psed)
            ->put('/settings/absorption-eligibilities', ['eligibilities' => ['RA 1080 (Nurse)']])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(['RA 1080 (Nurse)'], AbsorptionEligibility::pluck('eligibility')->all());
        $this->assertSame(1, $this->countedInOctober());
        $this->assertSame('RA 1080 (Nurse)', Appointment::firstTimeApprovedBetween(CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'))->value('eligibility_type'));
        $this->assertTrue(AuditLog::where('action', 'absorption.update')->exists());
    }

    public function test_the_page_lists_the_eligibilities_with_what_is_ticked(): void
    {
        $this->absorbed('RA 1080 (Nurse)');

        $this->actingAs($this->psed)->get('/settings/absorption-eligibilities')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/AbsorptionEligibilities')
                ->where('eligibilities', fn ($list) => collect($list)->contains(fn ($e) => $e['name'] === 'CS Professional' && $e['counts'])
                    && collect($list)->contains(fn ($e) => $e['name'] === 'RA 1080 (Nurse)' && ! $e['counts'] && $e['appointments'] === 1)));
    }

    public function test_the_appointments_list_marks_and_filters_who_is_absorbed(): void
    {
        $absorbed = $this->absorbed('CS Professional');
        $nurse = $this->absorbed('RA 1080 (Nurse)');
        $pending = $this->absorbed('CS Subprofessional', ['csc_action' => null, 'action_date' => null]);
        Appointment::factory()->create(['field_office_id' => $this->office->id]);   // not a first-time entrant

        $rows = fn (string $query = '') => collect($this->actingAs($this->psed)->get('/appointments'.$query)
            ->assertOk()->viewData('page')['props']['appointments']['data'])->keyBy('id');

        $all = $rows();
        $this->assertSame('absorbed', $all[$absorbed->id]['absorption']);
        $this->assertSame('not_counted', $all[$nurse->id]['absorption']);
        $this->assertSame('awaiting', $all[$pending->id]['absorption']);

        $this->assertSame([$absorbed->id], $rows('?absorption=absorbed')->keys()->all());
    }

    public function test_the_details_label_a_first_time_entrant_only_when_absorption_counts_it(): void
    {
        $nurse = $this->absorbed('RA 1080 (Nurse)');
        $absorbed = $this->absorbed('CS Professional');

        $this->actingAs($this->psed)->getJson("/appointments/{$nurse->id}/details")
            ->assertJsonPath('absorption', null)
            ->assertJsonPath('flags', fn ($flags) => ! in_array('First-time entrant', $flags, true));
        $this->actingAs($this->psed)->getJson("/appointments/{$absorbed->id}/details")
            ->assertJsonPath('absorption.label', 'Absorbed')
            ->assertJsonPath('flags', fn ($flags) => in_array('First-time entrant', $flags, true));
    }

    public function test_analytics_shows_the_absorbed_beside_the_first_time_entrants(): void
    {
        $this->absorbed('CS Professional', ['date_received' => '2026-10-01']);
        $this->absorbed('RA 1080 (Nurse)', ['date_received' => '2026-10-01']);

        $flags = $this->actingAs($this->psed)->get('/statistics/appointments?year=2026')->viewData('page')['props']['stats']['flags'];

        $this->assertSame(2, $flags['first_time']);
        $this->assertSame(1, $flags['absorbed']);
    }

    public function test_field_office_staff_cannot_change_the_list(): void
    {
        $staff = User::factory()->fieldOffice($this->office->id)->create();

        $this->actingAs($staff)->get('/settings/absorption-eligibilities')->assertForbidden();
        $this->actingAs($staff)->put('/settings/absorption-eligibilities', ['eligibilities' => []])->assertForbidden();
        $this->assertSame(20, AbsorptionEligibility::count());
    }
}
