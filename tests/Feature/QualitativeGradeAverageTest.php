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

it('otorga A+ cuando todos los indicadores de OVP (5 por eje) son Siempre', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23, 24, 25];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, str_split('SSSSS'));

    $average = $service->calculateAverage(1, 'career_guidance', $indicators, $grades);

    expect($average)->toBe('A+');
});

it('normaliza la escala S/F/O/N para 5 indicadores', function (string $value, string $expected): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23, 24, 25];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, array_fill(0, 5, $value));

    $average = $service->calculateAverage(1, 'career_guidance', $indicators, $grades);

    expect($average)->toBe($expected);
})->with([
    'todas S' => ['S', 'A+'],
    'todas F' => ['F', 'B-'],
    'todas O' => ['O', 'C-'],
    'todas N' => ['N', 'E-'],
]);

it('conserva el resultado de A+ con 9 indicadores (Apoyo Integral)', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = range(1, 9);
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, array_fill(0, 9, 'S'));

    $average = $service->calculateAverage(1, 'classroom_support', $indicators, $grades);

    expect($average)->toBe('A+');
});

it('trata los indicadores vacios como cero al normalizar', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23, 24, 25];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, ['S', 'S', 'S', 'S', null]);

    $average = $service->calculateAverage(1, 'career_guidance', $indicators, $grades);

    expect($average)->toBe('B-');
});

it('calcula el promedio numerico de Animacion a la Lectura', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = [1, 2, 3, 4, 5, 6];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, ['10', '10', '10', '10', '10', '10']);

    $average = $service->calculateAverage(1, 'reading_promotion', $indicators, $grades);

    expect($average)->toBe('A+');
});

it('devuelve null cuando no hay ningun indicador calificado', function (): void {
    $service = app(QualitativeGradeService::class);
    $ids = [21, 22, 23];
    $indicators = qualitativeIndicators($ids);
    $grades = qualitativeGrades(1, $ids, [null, '', null]);

    expect($service->calculateAverage(1, 'career_guidance', $indicators, $grades))->toBeNull();
});
