<?php

namespace Tests\Feature;

use App\Enums\HeadType;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\FieldOffice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Releasing several appointments at once, from the list. */
class AppointmentReleaseTest extends TestCase
{
    use RefreshDatabase;

    private FieldOffice $office;   // headed by a Director II: PSED from SG 26

    private User $fo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 09:00:00');
        $this->office = FieldOffice::factory()->headedBy(HeadType::DirectorII)->create();
        $this->fo = User::factory()->fieldOffice($this->office->id)->create();
    }

    private function acted(array $attributes = [], string $action = 'Approved'): Appointment
    {
        return Appointment::factory()->acted('2026-12-10', $action)
            ->create($attributes + ['field_office_id' => $this->office->id, 'release_date' => null]);
    }

    private function release(array $ids, string $date = '2026-12-16', ?User $user = null)
    {
        return $this->actingAs($user ?? $this->fo)->from('/appointments')
            ->post('/appointments/release', ['ids' => $ids, 'release_date' => $date]);
    }

    public function test_the_ticked_appointments_are_released_and_each_is_audited(): void
    {
        $a = $this->acted();
        $b = $this->acted(action: 'Disapproved');

        $this->release([$a->id, $b->id])->assertRedirect('/appointments')->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->assertSame('2026-12-16', $a->fresh()->release_date->toDateString());
        $this->assertSame('2026-12-16', $b->fresh()->release_date->toDateString());
        $this->assertSame(2, AuditLog::where('action', 'appointment.update')->count());
    }

    public function test_one_that_cannot_be_released_stops_the_whole_batch(): void
    {
        $good = $this->acted();
        $others = [
            'pending' => Appointment::factory()->create(['field_office_id' => $this->office->id]),
            'released already' => $this->acted(['release_date' => '2026-12-11']),
            'processed by PSED' => $this->acted(['salary_grade' => 26]),
            'another office' => $this->acted(['field_office_id' => FieldOffice::factory()->create()->id]),
        ];

        foreach ($others as $why => $bad) {
            $this->release([$good->id, $bad->id])->assertSessionHasErrors('ids');
            $this->assertNull($good->fresh()->release_date, $why);
        }
    }

    public function test_the_release_date_is_between_the_date_of_action_and_today(): void
    {
        $a = $this->acted();

        $this->release([$a->id], '2026-12-09')->assertSessionHasErrors('ids');
        $this->release([$a->id], '2026-12-17')->assertSessionHasErrors('release_date');
        $this->assertNull($a->fresh()->release_date);
    }

    public function test_the_list_says_which_rows_this_user_can_release(): void
    {
        $mine = $this->acted();
        $psed = $this->acted(['salary_grade' => 26]);

        $rows = collect($this->actingAs($this->fo)->get('/appointments')->viewData('page')['props']['appointments']['data'])->keyBy('id');

        $this->assertTrue($rows[$mine->id]['can_release']);
        $this->assertFalse($rows[$psed->id]['can_release']);
    }
}
