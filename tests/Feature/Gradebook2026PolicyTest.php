<?php

use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Nivel;
use App\Models\Setting\EducationalSettings\Shift;
use App\Models\Setting\YearSettings\GradingScheme;
use App\Services\Academic\Gradebook2026PolicyService;

function makePolicyGrade(string $nivelName): Grade
{
    $shift = Shift::query()->create([
        'shift_name' => 'Matutina-2026-'.str()->random(6),
        'status' => 1,
    ]);
    $nivel = Nivel::query()->create([
        'shift_id' => $shift->id,
        'nivel_name' => $nivelName,
        'status' => 1,
    ]);

    return Grade::query()->create([
        'nivel_id' => $nivel->id,
        'grade_name' => 'Grado '.$nivelName,
        'section' => 'A',
        'status' => 1,
    ]);
}

it('trunca promedios sin redondear', function (): void {
    $service = app(Gradebook2026PolicyService::class);

    expect($service->truncate(6.999))->toBe(6.99)
        ->and($service->truncate(9.999))->toBe(9.99)
        ->and($service->truncate(7.0))->toBe(7.0);
});

it('bloquea el parcial III formativo en media superior y bachillerato', function (): void {
    $service = app(Gradebook2026PolicyService::class);
    $grade = makePolicyGrade('Educación_General_Básica_Superior');

    expect($service->allowsFormativePartial($grade->id, 1))->toBeTrue()
        ->and($service->allowsFormativePartial($grade->id, 2))->toBeTrue()
        ->and($service->allowsFormativePartial($grade->id, 3))->toBeFalse()
        ->and($service->formativePartialsForGrade($grade->id))->toBe([1, 2])
        ->and($service->allowsSummative($grade->id))->toBeTrue();
});

it('oculta la sumativa en inicial y preparatoria', function (): void {
    $service = app(Gradebook2026PolicyService::class);
    $initial = makePolicyGrade('Educación_Inicial');
    $preparatoria = makePolicyGrade('Educación_General_Básica_Preparatoria');

    expect($service->allowsSummative($initial->id))->toBeFalse()
        ->and($service->allowsSummative($preparatoria->id))->toBeFalse();
});

it('permite formativas y sumativa diferenciada en elemental', function (): void {
    $service = app(Gradebook2026PolicyService::class);
    $grade = makePolicyGrade('Educación_General_Básica_Elemental');

    expect($service->allowsFormativePartial($grade->id, 3))->toBeTrue()
        ->and($service->formativePartialsForGrade($grade->id))->toBe([1, 2, 3])
        ->and($service->allowsSummative($grade->id))->toBeTrue();
});

it('calcula equivalencias cuantitativas sobre notas truncadas', function (): void {
    $service = app(Gradebook2026PolicyService::class);

    expect($service->quantitativeEquivalent(10))->toBe('A+')
        ->and($service->quantitativeEquivalent(9.99))->toBe('A-')
        ->and($service->quantitativeEquivalent(8.99))->toBe('B+')
        ->and($service->quantitativeEquivalent(7.99))->toBe('B-')
        ->and($service->quantitativeEquivalent(6.99))->toBe('C+')
        ->and($service->quantitativeEquivalent(5.99))->toBe('C-')
        ->and($service->quantitativeEquivalent(4.99))->toBe('D+')
        ->and($service->quantitativeEquivalent(4.0))->toBe('D-')
        ->and($service->quantitativeEquivalent(2.99))->toBe('E+')
        ->and($service->quantitativeEquivalent(1.99))->toBe('E-');
});

it('aplica el rango normativo y la nota final del supletorio', function (): void {
    $service = app(Gradebook2026PolicyService::class);

    expect($service->isSupplementaryEligible(4.0))->toBeFalse()
        ->and($service->isSupplementaryEligible(4.01))->toBeTrue()
        ->and($service->isSupplementaryEligible(6.99))->toBeTrue()
        ->and($service->isSupplementaryEligible(7.0))->toBeFalse()
        ->and($service->annualFinalGrade(6.06, 8.5))->toBe(7.0)
        ->and($service->annualFinalGrade(6.06, 6.99))->toBe(6.06)
        ->and($service->annualFinalGrade(4.0, 10.0))->toBe(4.0)
        ->and($service->annualFinalGrade(null, 8.5))->toBeNull();
});

it('calcula el cierre trimestral con formativa 70, examen 20 y proyecto 10', function (): void {
    $scheme = GradingScheme::factory()->create([
        'formative_percentage' => 70,
        'exam_percentage' => 20,
        'project_percentage' => 10,
    ]);

    $average = app(Gradebook2026PolicyService::class)->trimesterAverage(8.999, 8.999, 7.999, $scheme);

    expect($average)->toBe(8.87);
});
