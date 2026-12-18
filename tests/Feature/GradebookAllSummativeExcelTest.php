<?php

use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentExam;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentProject;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('exporta el detalle de todas las sumativas en columnas separadas', function (): void {
    $context = syncGradebookContext();
    $student = $context['students']->first();

    ActivityGrade::factory()->create([
        'activity_id' => $context['activity']->id,
        'student_id' => $student->id,
        'grade' => 0,
        'recorded_by' => $context['teacher']->user_id,
    ]);
    StudentExam::create([
        'year_id' => $context['year']->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'trimester_id' => $context['trimester']->id,
        'student_id' => $student->id,
        'grade' => 8,
        'recorded_by' => $context['teacher']->user_id,
    ]);
    StudentProject::create([
        'year_id' => $context['year']->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'trimester_id' => $context['trimester']->id,
        'student_id' => $student->id,
        'grade' => 9,
        'recorded_by' => $context['teacher']->user_id,
    ]);

    $this->actingAs($context['teacher']->user);

    $response = $this->get(route('admin.summaries.gradebook.excel.all-summative', [
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'trimester_id' => $context['trimester']->id,
    ]));

    $response->assertSuccessful()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect((string) $sheet->getCell('C8')->getValue())->toContain('FORMATIVA')
        ->and((string) $sheet->getCell('D8')->getValue())->toContain('EXAMEN')
        ->and((string) $sheet->getCell('E8')->getValue())->toContain('PROYECTO')
        ->and((string) $sheet->getCell('F8')->getValue())->toContain('SUMATIVA')
        ->and((string) $sheet->getCell('G8')->getValue())->toContain('NOTA')
        ->and((string) $sheet->getCell('H8')->getValue())->toContain('CUALIT.')
        ->and((string) $sheet->getCell('I8')->getValue())->toContain('OBSERVACIÓN');

    $rows = collect(range(9, 11))->map(fn (int $row): array => [
        'name' => (string) $sheet->getCell('B'.$row)->getValue(),
        'formative' => $sheet->getCell('C'.$row)->getValue(),
        'exam' => $sheet->getCell('D'.$row)->getValue(),
        'project' => $sheet->getCell('E'.$row)->getValue(),
        'summative' => $sheet->getCell('F'.$row)->getValue(),
        'total' => $sheet->getCell('G'.$row)->getValue(),
        'qualitative' => $sheet->getCell('H'.$row)->getValue(),
        'observation' => $sheet->getCell('I'.$row)->getValue(),
    ])->keyBy('name');

    $target = $rows[(string) $student->user->full_name];

    expect((float) $target['formative'])->toBe(0.0)
        ->and((float) $target['exam'])->toBe(8.0)
        ->and((float) $target['project'])->toBe(9.0)
        ->and((float) $target['summative'])->toBe(1.66)
        ->and((float) $target['total'])->toBe(1.66)
        ->and($target['qualitative'])->toBe('NA')
        ->and($target['observation'])->toBeNull();
});

it('muestra en el encabezado el acceso al exportador completo', function (): void {
    $context = syncGradebookContext();

    $this->actingAs($context['teacher']->user)
        ->get(route('admin.summaries.gradebook.index'))
        ->assertSuccessful()
        ->assertSee('Todas las sumativas')
        ->assertSee(e(route('admin.summaries.gradebook.excel.all-summative', [
            'subject_id' => $context['subject']->id,
            'grade_id' => $context['grade']->id,
            'trimester_id' => $context['trimester']->id,
        ])), false);
});
