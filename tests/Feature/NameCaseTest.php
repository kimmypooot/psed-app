<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\FieldOffice;
use App\Support\NameCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Appointee names typed all in capitals (or all lowercase) are stored in name case. */
class NameCaseTest extends TestCase
{
    use RefreshDatabase;

    public static function names(): array
    {
        return [
            ['JUAN DELA CRUZ', 'Juan Dela Cruz'],
            ['juan', 'Juan'],
            ['PEÑA-NUÑEZ', 'Peña-Nuñez'],
            ["O'BRIEN", "O'Brien"],
            ['MCARTHUR', 'McArthur'],
            ['MACABOCSIT', 'Macabocsit'],
            ['MA.CRISTINA', 'Ma.Cristina'],
            ['JR.', 'Jr.'],
            ['III', 'III'],
            ['CRUZ IV', 'Cruz IV'],
            // Typed with both cases: someone meant it.
            ['dela Cruz', 'dela Cruz'],
            ['DeGuzman', 'DeGuzman'],
            [null, null],
        ];
    }

    #[DataProvider('names')]
    public function test_a_name_in_one_case_is_put_in_name_case(?string $typed, ?string $stored): void
    {
        $this->assertSame($stored, NameCase::fix($typed));
    }

    public function test_appointee_names_are_fixed_as_they_are_set(): void
    {
        $a = new Appointment(['last_name' => 'REYES', 'first_name' => 'ANA', 'middle_name' => 'CRUZ', 'name_extension' => 'JR.', 'position' => 'CLERK']);

        $this->assertSame('Reyes Jr., Ana Cruz', $a->full_name);
        $this->assertSame('CLERK', $a->position);
    }

    public function test_the_command_lists_the_changes_and_saves_them_only_when_told(): void
    {
        $a = Appointment::factory()->create(['field_office_id' => FieldOffice::factory()->create()->id]);
        // Stored before names were fixed on the way in.
        DB::table('appointments')->where('id', $a->id)->update(['last_name' => 'REYES', 'first_name' => 'ANA', 'middle_name' => null]);

        $this->artisan('cares:fix-names')->expectsOutputToContain('REYES, ANA -> Reyes, Ana')->assertSuccessful();
        $this->assertSame('REYES', $a->fresh()->last_name);

        $this->artisan('cares:fix-names', ['--apply' => true])->assertSuccessful();
        $this->assertSame('Reyes', $a->fresh()->last_name);
        $this->assertSame(1, AuditLog::where('action', 'appointment.update')->count());
    }
}
