<?php

declare(strict_types=1);

use App\Services\Academic\QualitativeGradeService;

/**
 * @param  array<int, int>  $indicatorIds
 * @return array<int, array{id: int}>
 */
function qualitativeIndicators(array $indicatorIds): array
{
    return array_map(fn (int $id): array => ['id' => $id], $indicatorIds);
}

/**
 * @param  array<int, int>  $indicatorIds
 * @param  array<int, string|null>  $values  valor por indicador
 * @return array<string, string|null>
 */
function qualitativeGrades(int $studentId, array $indicatorIds, array $values): array
{
    $grades = [];
    foreach ($indicatorIds as $index => $id) {
        $grades[$studentId.'_'.$id] = $values[$index] ?? null;
    }

    return $grades;
}

it('calcula OVP sumando los cinco indicadores sin promediar', function (array $values, string $expected): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23, 24, 25];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, $values);

    $average = $service->calculateAverage(1, 'career_guidance', $indicators, $grades);

    expect($average)->toBe($expected);
})->with([
    '3,3,3,3,3 (15)' => [['S', 'S', 'S', 'S', 'S'], 'A+'],
    '3,3,3,3,2 (14)' => [['S', 'S', 'S', 'S', 'F'], 'A+'],
    '3,3,2,2,2 (12)' => [['S', 'S', 'F', 'F', 'F'], 'A-'],
    '3,3,2,1,1 (10)' => [['S', 'S', 'F', 'O', 'O'], 'A-'],
    '2,2,2,2,1 (9)' => [['F', 'F', 'F', 'F', 'O'], 'B+'],
    '1,1,1,1,1 (5)' => [['O', 'O', 'O', 'O', 'O'], 'B+'],
    'ejemplo 3+3+2+3+2 (13)' => [['S', 'S', 'F', 'S', 'F'], 'A-'],
]);

it('no genera resultado OVP si falta un indicador o no es S, F u O', function (array $values): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23, 24, 25];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, $values);

    $average = $service->calculateAverage(1, 'career_guidance', $indicators, $grades);

    expect($average)->toBeNull();
})->with([
    'I5 nulo' => [['S', 'S', 'S', 'S', null]],
    'I5 vacio' => [['S', 'S', 'S', 'S', '']],
    'I5 con N' => [['S', 'S', 'S', 'S', 'N']],
]);

it('no genera resultado OVP si no hay exactamente cinco indicadores', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23, 24];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, ['S', 'S', 'S', 'S']);

    $average = $service->calculateAverage(1, 'career_guidance', $indicators, $grades);

    expect($average)->toBeNull();
});

it('conserva el resultado de A+ con 9 indicadores (Apoyo Integral)', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = range(1, 9);
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, array_fill(0, 9, 'S'));

    $average = $service->calculateAverage(1, 'classroom_support', $indicators, $grades);

    expect($average)->toBe('A+');
});

it('calcula el promedio numerico de Animacion a la Lectura', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = [1, 2, 3, 4, 5, 6];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, ['10', '10', '10', '10', '10', '10']);

    $average = $service->calculateAverage(1, 'reading_promotion', $indicators, $grades);

    expect($average)->toBe('A+');
});

it('calcula el promedio anual cualitativo con las valoraciones de cada periodo', function (): void {
    $service = app(QualitativeGradeService::class);

    expect($service->calculateAverageFromPeriods('career_guidance', [
        ['S', 'S', 'F', 'S', 'F'],
        ['S', 'S', 'S', 'S', 'S'],
        ['O', 'O', 'O', 'O', 'O'],
    ]))->toBe('A-')
        ->and($service->calculateAverageFromPeriods('career_guidance', [
            ['S', 'S', 'S', 'S', null],
        ]))->toBeNull()
        ->and($service->calculateAverageFromPeriods('career_guidance', [
            ['S', 'S', 'S', 'S', 'S'],
            ['S', 'S', 'S', 'S', 'S'],
            ['S', 'S', 'F', 'O', 'O'],
        ]))->toBe('A-')
        ->and($service->calculateAverageFromPeriods('reading_promotion', [
            ['8', '8', '8'],
            ['9', '9', '9'],
        ]))->toBe('A-');
});

it('devuelve null cuando no hay ningun indicador calificado', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23, 24, 25];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, [null, '', null, null, null]);

    expect($service->calculateAverage(1, 'career_guidance', $indicators, $grades))->toBeNull();
});
