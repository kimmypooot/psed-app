<?php

namespace App\Http\Controllers;

use App\Models\AbsorptionEligibility;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ReferenceValue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Which eligibilities count toward absorption: a first-time entrant is absorbed (Absorption Report, IPMR 5.1/5.2,
 * the dashboard) only when the eligibility used is CSC-issued. PSED ticks them from every eligibility the system
 * knows. PSED administrators only.
 */
class AbsorptionEligibilityController extends Controller
{
    public function index(): Response
    {
        $this->authorize('manage-offices');

        $ticked = AbsorptionEligibility::with('updater:id,name')->get()->keyBy('eligibility');
        // Every eligibility the system knows: the MOA's list, what appointments were encoded with, and what is ticked.
        $used = Appointment::whereNotNull('eligibility_type')->where('eligibility_type', '!=', 'N/A')
            ->groupBy('eligibility_type')->selectRaw('eligibility_type, COUNT(*) AS n')->pluck('n', 'eligibility_type');
        $names = ReferenceValue::where('type', 'eligibility_type')->where('value', '!=', 'N/A')->pluck('value')
            ->merge($used->keys())->merge($ticked->keys())->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        $last = $ticked->sortByDesc('updated_at')->first();

        return Inertia::render('Settings/AbsorptionEligibilities', [
            'eligibilities' => $names->map(fn (string $name) => [
                'name' => $name,
                'counts' => $ticked->has($name),
                'appointments' => (int) ($used[$name] ?? 0),
            ])->all(),
            'lastSet' => $last?->updated_by ? ['by' => $last->updater?->name, 'at' => $last->updated_at->toIso8601String()] : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('manage-offices');

        $data = $request->validate([
            'eligibilities' => ['present', 'array', 'max:500'],
            'eligibilities.*' => ['required', 'string', 'max:255', 'distinct'],
        ]);

        $before = AbsorptionEligibility::orderBy('eligibility')->pluck('eligibility')->all();
        $after = collect($data['eligibilities'])->map(fn ($e) => trim($e))->filter()->unique()->sort()->values()->all();

        DB::transaction(function () use ($after, $request) {
            AbsorptionEligibility::whereNotIn('eligibility', $after)->delete();
            foreach ($after as $eligibility) {
                AbsorptionEligibility::updateOrCreate(['eligibility' => $eligibility], ['updated_by' => $request->user()->id]);
            }
        });

        if ($before !== $after) {
            // The dashboard and analytics cache their figures; the absorbed counts just changed.
            Appointment::bumpStatsVersion();
            AuditLog::record('absorption.update', before: ['eligibilities' => $before], after: ['eligibilities' => $after]);
        }

        return back()->with('status', count($after).' eligibilit'.(count($after) === 1 ? 'y counts' : 'ies count').' toward absorption.');
    }
}
