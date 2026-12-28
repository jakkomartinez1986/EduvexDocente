<?php

use App\Models\Identity\Users\Student;

it('blinda el distrit del encabezado contra una escuela nula en todas las vistas de reportes PDF', function (string $view): void {
    $source = file_get_contents(resource_path('views/pdf/'.$view));

    expect($source)
        ->toContain('@if($school && $school->distrit)')
        ->and($source)->not->toContain('@if($school->distrit)');
})->with([
    'gradebook-formative' => ['gradebook-formative.blade.php'],
    'gradebook-summative' => ['gradebook-summative.blade.php'],
    'qualitative-report' => ['qualitative-report.blade.php'],
    'subject-annual-report' => ['subject-annual-report.blade.php'],
    'supletorio-report' => ['supletorio-report.blade.php'],
    'tutor-student-report' => ['tutor-student-report.blade.php'],
    'tutor-student-report-trimester' => ['tutor-student-report-trimester.blade.php'],
    'tutor-student-formative-trimester' => ['tutor-student-formative-trimester.blade.php'],
    'tutor-all-students-trimester' => ['tutor-all-students-trimester.blade.php'],
    'tutor-all-students-formative-partial' => ['tutor-all-students-formative-partial.blade.php'],
    'student-trimester-report' => ['student-trimester-report.blade.php'],
    'student-annual-report' => ['student-annual-report.blade.php'],
    'student-annual-report-body' => ['partials/student-annual-report-body.blade.php'],

]);

it('renderiza el reporte rediseñado del parcial con una sola firma del docente tutor', function (): void {
    $student = Student::factory()->create();

    $html = view('pdf.tutor-all-students-formative-partial', [
        'school' => null,
        'students' => collect([$student]),
        'subjectsData' => [[
            'name' => 'Matemática',
            'averages' => [$student->id => 6.5],
            'equivalents' => [$student->id => 'C+'],
        ]],
        'qualitativeByStudent' => [
            $student->id => [[
                'name' => 'Animación a la lectura',
                'averageLetter' => 'A+',
                'averageNumeric' => 9,
            ]],
        ],
        'behaviorByStudent' => [
            $student->id => [[
                'name' => 'Acompañamiento integral en el aula',
                'averageLetter' => 'B+',
                'indicators' => [[
                    'name' => 'Trabajo en equipo',
                    'value' => 'S',
                    'label' => 'Siempre',
                ]],
            ]],
        ],
        'recommendationsByStudent' => [$student->id => ['Matemática']],
        'partialNumber' => 1,
        'trimesterName' => 'Primer Trimestre',
        'levelName' => 'Bachillerato General',
        'gradeName' => '3ero BGU A',
        'shiftName' => 'Matutina',
        'yearName' => '2026-2027',
        'teacherName' => 'Docente de prueba',
        'generatedAt' => '25/10/2026 10:00',
    ])->render();

    expect($html)
        ->toContain('INFORME DE PROGRESO DE APRENDIZAJE')
        ->toContain('Animación a la lectura')
        ->toContain('Requiere refuerzo pedagógico')
        ->toContain('Recomendaciones para la mejora académica')
        ->not->toContain('Acompañamiento integral en el aula')
        ->not->toContain('Evaluación comportamental')
        ->not->toContain('Representante')
        ->and(substr_count($html, 'class="signature-line"'))->toBe(1);
});

it('renderiza el informe anual con trimestres, supletorio y resultado final normativo', function (): void {
    $student = Student::factory()->create();

    $html = view('pdf.student-annual-report', [
        'school' => null,
        'student' => $student,
        'subjectsData' => [[
            'name' => 'Inglés',
            'periods' => [
                ['total' => 7.53],
                ['total' => 5.60],
                ['total' => 6.25],
            ],
            'supletorio' => 8.50,
            'annual' => 6.46,
            'final' => 7.0,
            'equivalent' => 'B-',
            'status' => 'Aprobado por supletorio',
        ]],
        'annualSummary' => [
            'periodAverages' => [7.53, 5.60, 6.25],
            'annualAverage' => 7.0,
        ],
        'qualSubjectsData' => [[
            'name' => 'Acompañamiento integral en el aula',
            'periods' => [
                ['letter' => 'B+'],
                ['letter' => 'B+'],
                ['letter' => 'B+'],
            ],
            'annualLetter' => 'B+',
        ]],
        'attendanceSummary' => [
            'justified' => 1,
            'unjustified' => 2,
            'total' => 3,
        ],
        'promotionStatus' => 'PROMOVIDO',
        'recommendations' => [],
        'gradeName' => '3ero BGU A',
        'levelName' => 'Bachillerato General',
        'shiftName' => 'Matutina',
        'yearName' => '2026-2027',
        'teacherName' => 'Docente de prueba',
        'formativePercentage' => 70,
        'summativePercentage' => 30,
        'generatedAt' => '15/07/2027 10:00',
    ])->render();

    expect($html)
        ->toContain('Informe Final Anual de Aprendizaje')
        ->toContain('SUPLETORIO')
        ->toContain('PROMEDIO FINAL')
        ->toContain('8,50')
        ->toContain('7,00')
        ->toContain('Aprobado por supletorio')
        ->toContain('Acompañamiento integral en el aula')
        ->toContain('No hay una evaluación comportamental registrada en el sistema.')
        ->not->toContain('Recomendaciones para la mejora académica')
        ->not->toContain('No se registran asignaturas cuantitativas con promedio final igual o menor a 6,99')
        ->toContain('PROMOVIDO')
        ->and(substr_count($html, 'class="line"'))->toBe(1);
});
