<?php

use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentExam;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentProject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('exports summative grades to an xlsx with weighted totals', function () {
    $ctx = syncGradebookContext();

    $grades = [0.0, 8.5, 10.0];
    foreach ($ctx['students']->values() as $index => $student) {
        ActivityGrade::factory()->create([
            'activity_id' => $ctx['activity']->id,
            'student_id' => $student->id,
            'grade' => $grades[$index],
            'recorded_by' => $ctx['teacher']->user_id,
        ]);
    }

    $student = $ctx['students']->first();
    StudentExam::create([
        'year_id' => $ctx['year']->id,
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
        'student_id' => $student->id,
        'grade' => 8,
        'recorded_by' => $ctx['teacher']->user_id,
    ]);
    StudentProject::create([
        'year_id' => $ctx['year']->id,
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
        'student_id' => $student->id,
        'grade' => 9,
        'recorded_by' => $ctx['teacher']->user_id,
    ]);

    $this->actingAs($ctx['teacher']->user);

    $response = $this->get(route('admin.summaries.gradebook.excel.summative', [
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
    ]));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    expect($response->headers->get('content-disposition'))
        ->toContain('.xlsx')
        ->toContain('Notas_Sumativas');

    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect($sheet->getCell('A1')->getValue())->toBe($ctx['school']->name_school)
        ->and($sheet->getCell('A4')->getValue())->toBe('REPORTE DE CALIFICACIONES')
        ->and((string) $sheet->getCell('C8')->getValue())->toContain('FORMATIVA')
        ->and((string) $sheet->getCell('D8')->getValue())->toContain('SUMATIVA');

    $rows = collect(range(9, 11))->map(fn (int $row): array => [
        'name' => (string) $sheet->getCell('B'.$row)->getValue(),
        'formative' => $sheet->getCell('C'.$row)->getValue(),
        'sumative' => $sheet->getCell('D'.$row)->getValue(),
        'total' => $sheet->getCell('E'.$row)->getValue(),
        'qualitative' => $sheet->getCell('F'.$row)->getValue(),
        'observation' => $sheet->getCell('G'.$row)->getValue(),
    ])->keyBy('name');

    $studentName = (string) $student->user->full_name;
    $target = $rows[$studentName];

    expect((float) $target['formative'])->toBe(0.0)
        ->and((float) $target['sumative'])->toBe(1.66)
        ->and((float) $target['total'])->toBe(1.66)
        ->and($target['qualitative'])->toBe('NA')
        ->and($target['observation'])->toBeNull();
});

it('rejects summative excel export for a supletorio trimester', function () {
    $ctx = syncGradebookContext();
    $supletorio = AcademicPeriod::factory()->supletorio()->create(['year_id' => $ctx['year']->id]);

    $this->actingAs($ctx['teacher']->user);

    $this->get(route('admin.summaries.gradebook.excel.summative', [
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $supletorio->id,
    ]))->assertNotFound();
});
