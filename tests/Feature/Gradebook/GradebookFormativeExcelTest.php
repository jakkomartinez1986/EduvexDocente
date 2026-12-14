<?php

use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Setting\YearSettings\AcademicPeriod;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('exports formative grades to an xlsx matching the pdf layout', function () {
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

    $this->actingAs($ctx['teacher']->user);

    $response = $this->get(route('admin.summaries.gradebook.excel.formative', [
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
    ]));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    expect($response->headers->get('content-disposition'))
        ->toContain('.xlsx')
        ->toContain('Notas_Formativas');

    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect($sheet->getCell('A1')->getValue())->toBe($ctx['school']->name_school)
        ->and($sheet->getCell('A4')->getValue())->toBe('REPORTE DE CALIFICACIONES')
        ->and($sheet->getCell('C8')->getValue())->toBe($ctx['block']->name);

    $values = collect(range(10, 12))
        ->map(fn (int $row): float => (float) $sheet->getCell('C'.$row)->getValue())
        ->all();

    sort($values);

    expect($values)->toBe([0.0, 8.5, 10.0]);
});

it('rejects excel export for a supletorio trimester', function () {
    $ctx = syncGradebookContext();
    $supletorio = AcademicPeriod::factory()->supletorio()->create(['year_id' => $ctx['year']->id]);

    $this->actingAs($ctx['teacher']->user);

    $this->get(route('admin.summaries.gradebook.excel.formative', [
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $supletorio->id,
    ]))->assertNotFound();
});
