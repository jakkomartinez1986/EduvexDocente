<?php

declare(strict_types=1);

use App\Exports\StudentsTemplateExport;
use App\Models\Identity\Users\Student;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Nivel;
use App\Models\Setting\EducationalSettings\Shift;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use App\Services\AcademicYearService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Cache::flush();
    Storage::fake('local');

    foreach (['ADMIN', 'DOCENTE', 'ESTUDIANTE'] as $name) {
        Role::firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['description' => $name],
        );
    }

    ScolarYear::factory()->active()->create();
    Cache::forget(AcademicYearService::cacheKey());

    $shift = Shift::factory()->create();
    $nivel = Nivel::factory()->create(['shift_id' => $shift->id]);

    $this->grade = Grade::factory()->create(['nivel_id' => $nivel->id]);

    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');
    $this->actingAs($admin);
});

it('importa estudiantes desde la previsualizacion y la confirmacion', function (): void {
    $file = UploadedFile::fake()->createWithContent(
        'estudiantes.xlsx',
        Excel::raw(new StudentsTemplateExport, ExcelWriter::XLSX),
    );

    Livewire::test('pages::system.identity.students.import', ['gradeId' => $this->grade->id])
        ->set('file', $file)
        ->call('processFile')
        ->assertSet('showPreview', true)
        ->assertSet('validRows', 2)
        ->assertSet('errorRows', 0)
        ->call('confirmImport')
        ->assertRedirect(route('system.identity.students.index'));

    expect(Student::count())->toBe(2)
        ->and(Student::query()
            ->whereHas('user', fn ($query) => $query->whereIn('dni', ['0500000112', '0500000120']))
            ->count())->toBe(2);
});

it('muestra grado, seccion y jornada en el selector de grado', function (): void {
    $grade = $this->grade->fresh(['nivel.shift']);
    $label = $grade->grade_name.' - '.$grade->section.' - '.$grade->nivel->shift->shift_name;

    Livewire::test('pages::system.identity.students.import', ['gradeId' => $grade->id])
        ->assertSee($label);
});

it('muestra el error de confirmacion en la vista previa', function (): void {
    Livewire::test('pages::system.identity.students.import', ['gradeId' => $this->grade->id])
        ->set('showPreview', true)
        ->set('errorMessage', 'No se pudo guardar el archivo temporal de importacion.')
        ->assertSee('Error al importar')
        ->assertSee('No se pudo guardar el archivo temporal de importacion.');
});
