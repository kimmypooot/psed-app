<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The eligibilities that count toward absorption: a first-time entrant is absorbed (Absorption Report,
     * IPMR 5.1/5.2, the dashboard) only when the eligibility used is one of these, the CSC-issued ones.
     * PSED keeps the list at Settings > Absorption Eligibilities; these are the starting set.
     */
    public function up(): void
    {
        Schema::create('absorption_eligibilities', function (Blueprint $table) {
            $table->id();
            $table->string('eligibility')->unique();   // as appointments spell it (the MOA's RefData list)
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('absorption_eligibilities')->insert(array_map(fn (string $e) => [
            'eligibility' => $e, 'created_at' => $now, 'updated_at' => $now,
        ], [
            'CS Professional',
            'CS Subprofessional',
            'CSE-Preference Rating (Professional)',
            'CSE-Preference Rating (Subprofessional)',
            'Barangay Official Eligibility (BOE)',
            'Sangguniang Kabataan Official Eligibility (SKOE)',
            'Sangguniang Member (First Level) Eligibility',
            'Sangguniang Member (Second Level) Eligibility',
            'Barangay Health Worker Eligibility',
            'Barangay Nutrition Scholar Eligibility',
            'Honor Graduate Eligibility (PD 907)',
            'Foreign School Honor Graduate Eligibility',
            'Electronic Data Processing Eligibility',
            'Skills Eligibility',
            'Carpenter Eligibility (MC 11)',
            'Draftsman Eligibility (MC 11)',
            'Electrician Eligibility (MC 11)',
            'Mechanic Eligiblity (MC 11)',
            'Veteran Preference (Professional)',
            'Veteran Preference (Subprofessional)',
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('absorption_eligibilities');
    }
};
