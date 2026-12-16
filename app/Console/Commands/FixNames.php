<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\AuditLog;
use Illuminate\Console\Command;

/** Puts stored appointee names that are all capitals (or all lowercase) in name case. Lists only, unless --apply. */
class FixNames extends Command
{
    protected $signature = 'cares:fix-names {--apply : Save the changes (without it they are only listed)}';

    protected $description = 'Fix appointee names typed all in capitals or all lowercase';

    private const FIELDS = ['last_name', 'first_name', 'middle_name', 'name_extension'];

    public function handle(): int
    {
        $apply = $this->option('apply');
        $changed = 0;

        Appointment::query()->chunkById(500, function ($appointments) use ($apply, &$changed) {
            foreach ($appointments as $a) {
                $before = $a->only(self::FIELDS);
                $old = $a->full_name;
                foreach (self::FIELDS as $field) {
                    $a->{$field} = $a->{$field};   // the model's own setter does the fixing
                }

                if (! $a->isDirty(self::FIELDS)) {
                    continue;
                }

                $changed++;
                $this->line("#{$a->id}  {$old} -> {$a->full_name}");

                if ($apply) {
                    $a->saveQuietly();   // names only: no re-routing of who processes it
                    AuditLog::record('appointment.update', $a, before: $before, after: $a->only(self::FIELDS));
                }
            }
        });

        $this->info(match (true) {
            $changed === 0 => 'No names need fixing.',
            $apply => "{$changed} fixed.",
            default => "{$changed} would change. Run again with --apply to save.",
        });

        return self::SUCCESS;
    }
}
