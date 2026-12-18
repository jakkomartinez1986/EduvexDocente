<?php

use App\Models\Academic\GradeBook\Summaries\Supplementary\ExamRecovery;

it('calcula la nota final del refuerzo de examen con la regla A/B/C', function (
    float $original,
    float $recovery,
    float $expected,
): void {
    expect(ExamRecovery::computeFinalGrade($original, $recovery, ExamRecovery::METHOD_AVERAGE))
        ->toBe($expected);
})->with([
    'A: promedio simple' => [6.0, 4.0, 5.0],
    'A: trunca a 2 decimales' => [5.55, 6.66, 6.1],
    'A: topa en 7' => [6.0, 10.0, 7.0],
    'B: promedio bajo el tope' => [7.0, 8.0, 7.5],
    'B: trunca a 2 decimales' => [7.3, 7.41, 7.35],
    'B: topa en 9' => [8.5, 10.0, 9.0],
    'C: conserva la original en 9' => [9.0, 10.0, 9.0],
    'C: conserva la original por encima de 9' => [9.5, 2.0, 9.5],
    'C: trunca la original' => [9.256, 2.0, 9.25],
]);

it('ignora el método de actualización en el refuerzo de examen', function (float $original, float $recovery): void {
    expect(ExamRecovery::computeFinalGrade($original, $recovery, ExamRecovery::METHOD_HIGHEST))
        ->toBe(ExamRecovery::computeFinalGrade($original, $recovery, ExamRecovery::METHOD_AVERAGE));
})->with([
    'A' => [6.0, 10.0],
    'B' => [8.5, 10.0],
    'C' => [9.5, 2.0],
]);
