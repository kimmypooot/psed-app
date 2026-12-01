<?php

namespace Tests\Feature;

use App\Enums\SubmissionStatus;
use App\Models\Appointment;
use App\Models\FieldOffice;
use App\Models\ReportSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ImisSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_feed_is_off_without_a_key_and_refuses_a_wrong_one(): void
    {
        config(['services.imis.feed_key' => null]);
        $this->getJson('/api/imis/summary')->assertNotFound();

        config(['services.imis.feed_key' => 'secret']);
        $this->getJson('/api/imis/summary', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    }

    public function test_the_feed_reports_totals_in_the_imis_format(): void
    {
        Carbon::setTestNow('2026-10-15 09:00:00');
        config(['services.imis.feed_key' => 'secret']);

        $office = FieldOffice::factory()->create();

        // Received this month: one routed to Field Office (salary grade high enough),
        // one routed to PSED (the booted() hook decides, so pin via a high/low grade mix).
        Appointment::factory()->for($office, 'fieldOffice')->create(['date_received' => '2026-10-05', 'salary_grade' => 1]);
        Appointment::factory()->for($office, 'fieldOffice')->create(['date_received' => '2026-10-10', 'salary_grade' => 24]);
        // Last month: must not count toward this month's figures.
        Appointment::factory()->for($office, 'fieldOffice')->create(['date_received' => '2026-09-20', 'salary_grade' => 1]);

        // Backlog: unacted (pending).
        Appointment::factory()->for($office, 'fieldOffice')->pending()->create(['date_received' => '2026-10-01']);

        // Acted this month.
        Appointment::factory()->for($office, 'fieldOffice')->acted('2026-10-12')->create(['date_received' => '2026-09-01']);
        // Acted last month: must not count toward this month's acted total.
        Appointment::factory()->for($office, 'fieldOffice')->acted('2026-09-15')->create(['date_received' => '2026-09-01']);

        ReportSubmission::create([
            'field_office_id' => $office->id, 'type' => 'ipmr', 'year' => 2026, 'month' => 10,
            'status' => SubmissionStatus::Submitted, 'file_path' => 'x.xlsx', 'file_name' => 'x.xlsx',
        ]);
        ReportSubmission::create([
            'field_office_id' => $office->id, 'type' => 'mrap', 'year' => 2026, 'month' => 10,
            'status' => SubmissionStatus::Accepted, 'file_path' => 'y.xlsx', 'file_name' => 'y.xlsx',
        ]);

        $response = $this->getJson('/api/imis/summary', ['Authorization' => 'Bearer secret'])
            ->assertOk()
            ->assertJsonPath('version', 1);

        $metrics = collect($response->json('metrics'))->keyBy('key');

        // 3, not 2: the backlog appointment below was also received in October.
        $this->assertSame(3, $metrics['appointments.received_month']['value']);
        $this->assertSame(
            ['Field Office' => 2, 'PSED' => 1],
            collect($metrics['appointments.received_month']['breakdown'])->pluck('value', 'label')->all(),
        );

        // Backlog counts every appointment with no final action yet, not just the
        // one explicitly marked pending: the three "received this month" rows above
        // never got an action either.
        $this->assertSame(4, $metrics['appointments.backlog']['value']);
        $this->assertSame(1, $metrics['appointments.acted_month']['value']);

        $this->assertSame(1, $metrics['reports.pending_review']['value']);
        $this->assertSame(
            ['IPMR' => 1, 'MRAP' => 0, 'MOA' => 0, 'Absorption Report' => 0],
            collect($metrics['reports.pending_review']['breakdown'])->pluck('value', 'label')->all(),
        );
    }
}
