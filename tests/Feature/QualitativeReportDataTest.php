<?php

declare(strict_types=1);

use App\Models\Academic\GradeBook\Cualitatives\CareerGuidance\CareerGuidance;
use App\Models\Academic\GradeBook\Cualitatives\CareerGuidance\CareerGuidanceIndicator;
use App\Models\Academic\GradeBook\Cualitatives\ReadingPromotion\ReadingPromotion;
use App\Models\Academic\GradeBook\Cualitatives\ReadingPromotion\ReadingPromotionIndicator;
use App\Services\Reports\GradebookPdfService;

function buildQualitativeReportData(string $type, array $context, int $studentId): array
{
    $service = app(GradebookPdfService::class);
    $method = new ReflectionMethod($service, 'buildQualitativeData');
    $method->setAccessible(true);

    return $method->invoke(
        $service,
        $type,
        $context['subject'],
        $context['grade']->id,
        $studentId,
        $context['year']->id,
        collect([$context['trimester']]),
    );
}

it('filtra los indicadores de OVP por eje y suma los cinco S como A+', function (): void {
    $context = syncContext();
    $context['grade']->update(['grade_name' => '8° EGB Basica Superior']);
    $student = $context['students']->first();

    $indicators = CareerGuidanceIndicator::where('eje', 'Autoconocimiento')->orderBy('order')->get();
    expect($indicators)->toHaveCount(5);

    $indicators->each(fn (CareerGuidanceIndicator $indicator) => CareerGuidance::create([
        'student_id' => $student->id,
        'indicator_id' => $indicator->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'trimester_id' => $context['trimester']->id,
        'year_id' => $context['year']->id,
        'value' => 'S',
    ]));

    $result = buildQualitativeReportData('career_guidance', $context, $student->id);

    expect($result['periods'][0]['letter'])->toBe('A+');
});

it('divide la nota de lectura entre el total de indicadores (vacios cuentan como cero)', function (): void {
    $context = syncContext();
    $context['grade']->update(['grade_name' => '8° EGB Basica Superior']);
    $student = $context['students']->first();

    $indicators = ReadingPromotionIndicator::orderBy('order')->get();
    expect($indicators)->toHaveCount(6);

    $indicators->take(3)->each(fn (ReadingPromotionIndicator $indicator) => ReadingPromotion::create([
        'student_id' => $student->id,
        'indicator_id' => $indicator->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'trimester_id' => $context['trimester']->id,
        'year_id' => $context['year']->id,
        'value' => '10',
    ]));

    $result = buildQualitativeReportData('reading_promotion', $context, $student->id);

    // 30 / 6 indicadores = 5 (C-). Si se dividiera entre los 3 calificados daria A+.
    expect($result['periods'][0]['letter'])->toBe('C-');
});

it('muestra guion cuando no hay datos cualitativos registrados', function (): void {
    $context = syncContext();
    $context['grade']->update(['grade_name' => '8° EGB Basica Superior']);
    $student = $context['students']->first();

    $result = buildQualitativeReportData('career_guidance', $context, $student->id);

    expect($result['periods'][0]['letter'])->toBe('-')
        ->and($result['annualLetter'])->toBe('-');
});
