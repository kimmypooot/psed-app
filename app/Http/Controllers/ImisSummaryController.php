<?php

namespace App\Http\Controllers;

use App\Enums\Processor;
use App\Enums\ReportType;
use App\Enums\SubmissionStatus;
use App\Models\Appointment;
use App\Models\ReportSubmission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * CARES's summary for the IMIS Executive Dashboard: totals only, in the IMIS
 * summary feed format (version 1, ../imis_v2 docs/executive-feed.md). IMIS
 * calls it every 30 minutes with the key generated in IMIS as a bearer
 * token (IMIS_FEED_KEY). The figures are starters until management agrees
 * which ones to track.
 */
class ImisSummaryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $key = (string) config('services.imis.feed_key');
        abort_if($key === '', 404);
        abort_unless(hash_equals($key, (string) $request->bearerToken()), 401);

        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();
        $receivedThisMonth = Appointment::query()->receivedBetween($monthStart, $monthEnd);

        return response()->json([
            'version' => 1,
            'generated_at' => now()->toIso8601String(),
            'metrics' => [
                [
                    'key' => 'appointments.received_month',
                    'label' => 'Appointments received this month',
                    'value' => (clone $receivedThisMonth)->count(),
                    'unit' => 'count',
                    'period' => $monthStart->format('F Y'),
                    'breakdown' => $this->byProcessor(clone $receivedThisMonth),
                ],
                [
                    'key' => 'appointments.backlog',
                    'label' => 'Appointments awaiting action',
                    'value' => Appointment::query()->unacted()->count(),
                    'unit' => 'count',
                ],
                [
                    'key' => 'appointments.acted_month',
                    'label' => 'Appointments acted upon this month',
                    'value' => Appointment::query()->actedBetween($monthStart, $monthEnd)->count(),
                    'unit' => 'count',
                    'period' => $monthStart->format('F Y'),
                ],
                [
                    'key' => 'reports.pending_review',
                    'label' => 'Field Office reports awaiting PSED review',
                    'value' => ReportSubmission::query()->where('status', SubmissionStatus::Submitted)->count(),
                    'unit' => 'count',
                    'breakdown' => $this->byReportType(),
                ],
            ],
        ]);
    }

    /**
     * @param  Builder<Appointment>  $query
     * @return list<array{label: string, value: int}>
     */
    private function byProcessor($query): array
    {
        // `toBase()`: a plain query, not Eloquent-cast, so pluck's keys are
        // the raw column values IMIS can safely count by.
        $totals = $query->toBase()->selectRaw('processed_by, COUNT(*) as total')->groupBy('processed_by')->pluck('total', 'processed_by');

        return array_map(fn (Processor $processor) => [
            'label' => $processor->label(),
            'value' => (int) ($totals[$processor->value] ?? 0),
        ], Processor::cases());
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    private function byReportType(): array
    {
        $totals = ReportSubmission::query()
            ->where('status', SubmissionStatus::Submitted)
            ->toBase()
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return array_map(fn (ReportType $type) => [
            'label' => $type->label(),
            'value' => (int) ($totals[$type->value] ?? 0),
        ], ReportType::cases());
    }
}
