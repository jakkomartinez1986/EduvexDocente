<?php

declare(strict_types=1);

use App\Exports\StudentsTemplateExport;
use App\Exports\TeachersTemplateExport;
use App\Imports\StudentsImport;
use App\Imports\TeachersImport;
use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Cache::flush();

    foreach (['DOCENTE', 'ESTUDIANTE'] as $name) {
        Role::firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['description' => $name],
        );
    }
});

/**
 * @return array<string, string>
 */
function sequentialImportRow(object $export, int $index = 0): array
{
    $headings = $export->headings();
    $values = $export->array()[$index];

    return array_combine(
        array_map('mb_strtolower', $headings),
        array_map(fn (mixed $value): string => (string) $value, $values),
    );
}

it('no reutiliza el codigo de un estudiante eliminado logicamente', function (): void {
    Student::factory()->create([
        'id' => 137,
        'user_id' => User::factory()->create(['dni' => '0999999903'])->id,
        'student_code' => 'EST-000000137',
    ]);

    $trashed = Student::factory()->create([
        'id' => 138,
        'user_id' => User::factory()->create(['dni' => '0999999904'])->id,
        'student_code' => 'EST-000000138',
    ]);
    $trashed->delete();

    $import = new StudentsImport(previewOnly: false);
    $import->collection(collect([sequentialImportRow(new StudentsTemplateExport)]));

    expect($import->getErrorRows())->toBe(0)
        ->and(Student::withTrashed()->where('student_code', 'EST-000000139')->exists())->toBeTrue();
});

it('no reutiliza el codigo de un docente eliminado logicamente', function (): void {
    Teacher::factory()->create([
        'id' => 1,
        'user_id' => User::factory()->create(['dni' => '0999999901'])->id,
        'teacher_code' => 'DOC-0001',
    ]);

    $trashed = Teacher::factory()->create([
        'id' => 2,
        'user_id' => User::factory()->create(['dni' => '0999999902'])->id,
        'teacher_code' => 'DOC-0002',
    ]);
    $trashed->delete();

    $import = new TeachersImport(previewOnly: false);
    $import->collection(collect([sequentialImportRow(new TeachersTemplateExport)]));

    expect($import->getErrorRows())->toBe(0)
        ->and(Teacher::withTrashed()->where('teacher_code', 'DOC-0003')->exists())->toBeTrue();
});
