<?php

declare(strict_types=1);

use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralConsolidation;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralEvaluationSetting;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupport;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupportIndicator;
use App\Models\Security\Authorizations\Role;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Models\User;
use App\Services\Academic\BehavioralEvaluationService;
use App\Services\Reports\GradebookPdfService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();

    foreach (['ADMIN', 'SUPER-ADMIN', 'DOCENTE'] as $name) {
        Role::firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['description' => $name],
        );
    }
});

function behaviorIndicators(): array
{
    return [
        'emotional' => IntegralClassroomSupportIndicator::where('eje', BehavioralEvaluationService::EMOTIONAL_EJE)->firstOrFail(),
        'social' => IntegralClassroomSupportIndicator::where('eje', BehavioralEvaluationService::SOCIAL_EJE)->orderBy('order')->get()->values()->all(),
        'cognitive' => IntegralClassroomSupportIndicator::where('eje', 'Habilidades Cognitivas')->orderBy('order')->get()->values()->all(),
    ];
}

function createBehavioralSetting(int $yearId, ?array $socialIds = null): BehavioralEvaluationSetting
{
    $indicators = behaviorIndicators();

    return app(BehavioralEvaluationService::class)->saveSetting(
        $yearId,
        $socialIds ?? array_map(fn (IntegralClassroomSupportIndicator $i): int => (int) $i->id, array_slice($indicators['social'], 0, 3)),
        BehavioralEvaluationService::DEFAULT_THRESHOLDS,
    );
}

function recordBehaviorValues(array $context, int $studentId, array $valuesByIndicatorId, ?int $trimesterId = null): void
{
    foreach ($valuesByIndicatorId as $indicatorId => $value) {
        IntegralClassroomSupport::create([
            'student_id' => $studentId,
            'skill_id' => $indicatorId,
            'subject_id' => $context['subject']->id,
            'grade_id' => $context['grade']->id,
            'trimester_id' => $trimesterId ?? $context['trimester']->id,
            'year_id' => $context['year']->id,
            'value' => $value,
            'recorded_by' => $context['teacher']->user_id,
        ]);
    }
}

function allIndicatorValues(): array
{
    return IntegralClassroomSupportIndicator::orderBy('order')->get()
        ->mapWithKeys(fn (IntegralClassroomSupportIndicator $i): array => [(int) $i->id => 'S'])
        ->all();
}

it('rechaza configuraciones con menos o mas de tres habilidades sociales o fuera del eje', function (string $case): void {
    $context = syncContext();
    $indicators = behaviorIndicators();

    $selected = match ($case) {
        'dos' => array_slice(array_map(fn ($i): int => (int) $i->id, $indicators['social']), 0, 2),
        'cuatro' => array_map(fn ($i): int => (int) $i->id, $indicators['social']),
        'cognitiva' => [
            (int) $indicators['social'][0]->id,
            (int) $indicators['social'][1]->id,
            (int) $indicators['cognitive'][0]->id,
        ],
    };

    expect(fn () => createBehavioralSetting((int) $context['year']->id, $selected))
        ->toThrow(InvalidArgumentException::class);
})->with(['dos', 'cuatro', 'cognitiva']);

it('rechaza matrices incompletas, solapadas o con descripciones repetidas', function (array $thresholds): void {
    $context = syncContext();
    $indicators = behaviorIndicators();
    $service = app(BehavioralEvaluationService::class);

    expect(fn () => $service->saveSetting(
        (int) $context['year']->id,
        array_map(fn ($i): int => (int) $i->id, array_slice($indicators['social'], 0, 3)),
        $thresholds,
    ))->toThrow(InvalidArgumentException::class);
})->with([
    'hueco' => [[
        ['min' => 15, 'max' => 16, 'description' => BehavioralEvaluationService::DESCRIPTIONS[0]],
        ['min' => 12, 'max' => 14, 'description' => BehavioralEvaluationService::DESCRIPTIONS[1]],
        ['min' => 9, 'max' => 10, 'description' => BehavioralEvaluationService::DESCRIPTIONS[2]],
        ['min' => 6, 'max' => 8, 'description' => BehavioralEvaluationService::DESCRIPTIONS[3]],
        ['min' => 4, 'max' => 5, 'description' => BehavioralEvaluationService::DESCRIPTIONS[4]],
    ]],
    'solape' => [[
        ['min' => 15, 'max' => 16, 'description' => BehavioralEvaluationService::DESCRIPTIONS[0]],
        ['min' => 12, 'max' => 15, 'description' => BehavioralEvaluationService::DESCRIPTIONS[1]],
        ['min' => 9, 'max' => 11, 'description' => BehavioralEvaluationService::DESCRIPTIONS[2]],
        ['min' => 6, 'max' => 8, 'description' => BehavioralEvaluationService::DESCRIPTIONS[3]],
        ['min' => 4, 'max' => 5, 'description' => BehavioralEvaluationService::DESCRIPTIONS[4]],
    ]],
    'descripcion repetida' => [[
        ['min' => 15, 'max' => 16, 'description' => BehavioralEvaluationService::DESCRIPTIONS[0]],
        ['min' => 12, 'max' => 14, 'description' => BehavioralEvaluationService::DESCRIPTIONS[1]],
        ['min' => 9, 'max' => 11, 'description' => BehavioralEvaluationService::DESCRIPTIONS[2]],
        ['min' => 6, 'max' => 8, 'description' => BehavioralEvaluationService::DESCRIPTIONS[0]],
        ['min' => 4, 'max' => 5, 'description' => BehavioralEvaluationService::DESCRIPTIONS[4]],
    ]],
]);

it('cubre los 13 puntajes posibles de 4 a 16 sin ambiguedad con la matriz por defecto', function (): void {
    $service = app(BehavioralEvaluationService::class);

    for ($score = 4; $score <= 16; $score++) {
        expect($service->descriptionForScore($score, BehavioralEvaluationService::DEFAULT_THRESHOLDS))
            ->toBeString()
            ->toBeIn(BehavioralEvaluationService::DESCRIPTIONS);
    }

    expect($service->descriptionForScore(17, BehavioralEvaluationService::DEFAULT_THRESHOLDS))->toBeNull();
});

it('separa cinco indicadores de acompanamiento y cuatro de comportamiento', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $setting = createBehavioralSetting((int) $context['year']->id);
    recordBehaviorValues($context, (int) $student->id, allIndicatorValues());

    $result = app(BehavioralEvaluationService::class)->consolidateForStudent((int) $student->id, (int) $context['year']->id);

    expect($result['setting']->id)->toBe($setting->id)
        ->and($result['support_letter'])->toBe('A+')
        ->and($result['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[0])
        ->and($result['is_ambiguous'])->toBeFalse()
        ->and($result['consolidation']->version)->toBe(1);
});

it('muestra comportamiento sobresaliente con promedio global inferior a A+', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $indicators = behaviorIndicators();
    createBehavioralSetting((int) $context['year']->id);

    $values = allIndicatorValues();
    foreach ($indicators['cognitive'] as $indicator) {
        $values[(int) $indicator->id] = 'O';
    }
    $values[(int) $indicators['social'][3]->id] = 'O';
    recordBehaviorValues($context, (int) $student->id, $values);

    $result = app(BehavioralEvaluationService::class)->consolidateForStudent((int) $student->id, (int) $context['year']->id);

    expect($result['support_letter'])->toBe('C-')
        ->and($result['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[0]);
});

it('muestra descripcion de fortalecimiento cuando el acompanamiento es A+', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $indicators = behaviorIndicators();
    createBehavioralSetting((int) $context['year']->id);

    $values = allIndicatorValues();
    $values[(int) $indicators['emotional']->id] = 'N';
    foreach (array_slice($indicators['social'], 0, 3) as $indicator) {
        $values[(int) $indicator->id] = 'N';
    }
    recordBehaviorValues($context, (int) $student->id, $values);

    $result = app(BehavioralEvaluationService::class)->consolidateForStudent((int) $student->id, (int) $context['year']->id);

    expect($result['support_letter'])->toBe('A+')
        ->and($result['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[4]);
});

it('detecta dificultad en habilidades comportamentales y marca ambiguedad sin datos', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $indicators = behaviorIndicators();
    createBehavioralSetting((int) $context['year']->id);

    $empty = app(BehavioralEvaluationService::class)->consolidateForStudent((int) $student->id, (int) $context['year']->id);
    expect($empty['is_ambiguous'])->toBeTrue()
        ->and($empty['behavior_description'])->toBeNull()
        ->and($empty['support_letter'])->toBeNull();

    $values = allIndicatorValues();
    $values[(int) $indicators['emotional']->id] = 'S';
    $values[(int) $indicators['social'][0]->id] = 'F';
    $values[(int) $indicators['social'][1]->id] = 'F';
    $values[(int) $indicators['social'][2]->id] = 'O';
    recordBehaviorValues($context, (int) $student->id, $values);

    $result = app(BehavioralEvaluationService::class)->consolidateForStudent((int) $student->id, (int) $context['year']->id);

    expect($result['is_ambiguous'])->toBeFalse()
        ->and($result['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[1]);
});

it('cambia el resultado segun las tres habilidades sociales configuradas', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $indicators = behaviorIndicators();
    $firstSelection = array_map(fn ($i): int => (int) $i->id, array_slice($indicators['social'], 0, 3));
    $secondSelection = [
        (int) $indicators['social'][0]->id,
        (int) $indicators['social'][1]->id,
        (int) $indicators['social'][3]->id,
    ];

    createBehavioralSetting((int) $context['year']->id, $firstSelection);

    $values = allIndicatorValues();
    $values[(int) $indicators['social'][2]->id] = 'N';
    $values[(int) $indicators['social'][3]->id] = 'S';
    recordBehaviorValues($context, (int) $student->id, $values);

    $first = app(BehavioralEvaluationService::class)->consolidateForStudent((int) $student->id, (int) $context['year']->id);
    expect($first['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[1]);

    createBehavioralSetting((int) $context['year']->id, $secondSelection);

    $second = app(BehavioralEvaluationService::class)->consolidateForStudent((int) $student->id, (int) $context['year']->id);
    expect($second['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[0]);
});

it('congela tras cierre de junta y exige recalculo autorizado con trazabilidad e invalidacion', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $setting = createBehavioralSetting((int) $context['year']->id);
    $service = app(BehavioralEvaluationService::class);
    $yearId = (int) $context['year']->id;
    $studentId = (int) $student->id;

    recordBehaviorValues($context, $studentId, allIndicatorValues());
    $initial = $service->consolidateForStudent($studentId, $yearId);
    expect($initial['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[0]);

    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');
    $docente = $context['teacher']->user;

    $service->closeGrades($yearId, null, (int) $admin->id);
    expect($service->activeSetting($yearId)?->status)->toBe(BehavioralEvaluationSetting::STATUS_FROZEN);

    $indicators = behaviorIndicators();
    IntegralClassroomSupport::where('student_id', $studentId)
        ->where('skill_id', (int) $indicators['emotional']->id)
        ->update(['value' => 'N']);

    $blocked = $service->consolidateForStudent($studentId, $yearId);
    expect($blocked['requires_authorized_recalculation'])->toBeTrue()
        ->and($blocked['consolidation']->version)->toBe(1)
        ->and(BehavioralConsolidation::where('student_id', $studentId)->count())->toBe(1);

    expect(fn () => $service->recalculateAuthorized($yearId, $studentId, null, $docente))
        ->toThrow(AuthorizationException::class);

    $tutorSubject = Subject::factory()->create(['subject_name' => 'Acompañamiento integral en el aula']);
    ClassSchedule::factory()->create([
        'year_id' => $yearId,
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $tutorSubject->id,
        'grade_id' => $context['grade']->id,
        'day' => 'MARTES',
        'start_time' => '07:00',
        'end_time' => '08:00',
    ]);

    $pdfService = app(GradebookPdfService::class);
    $ctx = [
        'teacher_id' => $context['teacher']->id,
        'student_id' => $studentId,
        'trimester_id' => $context['trimester']->id,
    ];
    $filenameBefore = $pdfService->filename(GradebookPdfService::STUDENT_ANNUAL, $ctx);

    $recalculated = $service->recalculateAuthorized($yearId, $studentId, null, $admin, 'Correccion de registro tras Junta');
    expect($recalculated->version)->toBe(2)
        ->and($recalculated->reason)->toBe('Correccion de registro tras Junta')
        ->and($recalculated->triggered_by)->toBe((int) $admin->id)
        ->and($recalculated->closed_under_lock)->toBeTrue()
        ->and($recalculated->setting_id)->toBe($setting->id);

    expect($service->consolidateForStudent($studentId, $yearId)['requires_authorized_recalculation'])->toBeFalse()
        ->and($pdfService->filename(GradebookPdfService::STUDENT_ANNUAL, $ctx))->not->toBe($filenameBefore);
});

it('recalcula autorizadamente divergencias tras cierre mediante el comando artisan', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $yearId = (int) $context['year']->id;
    $studentId = (int) $student->id;
    createBehavioralSetting($yearId);
    recordBehaviorValues($context, $studentId, allIndicatorValues());

    $service = app(BehavioralEvaluationService::class);
    $service->consolidateForStudent($studentId, $yearId);

    $admin = User::factory()->create();
    $admin->assignRole('SUPER-ADMIN');
    $service->closeGrades($yearId, null, (int) $admin->id);

    IntegralClassroomSupport::where('student_id', $studentId)
        ->where('skill_id', (int) behaviorIndicators()['emotional']->id)
        ->update(['value' => 'N']);

    $this->artisan('behavioral:recalculate', ['--year' => $yearId, '--actor' => $admin->id, '--reason' => 'Ajuste autorizado'])
        ->assertSuccessful();

    $latest = BehavioralConsolidation::where('student_id', $studentId)
        ->where('year_id', $yearId)
        ->orderByDesc('version')
        ->firstOrFail();

    expect($latest->version)->toBe(2)
        ->and($latest->reason)->toBe('Ajuste autorizado')
        ->and($latest->triggered_by)->toBe((int) $admin->id);
});

it('mantiene aislados los periodos y años academicos', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    $yearId = (int) $context['year']->id;
    $studentId = (int) $student->id;
    createBehavioralSetting($yearId);

    $secondPeriod = AcademicPeriod::factory()->create([
        'year_id' => $yearId,
        'trimester_name' => 'Segundo Trimestre',
    ]);

    recordBehaviorValues($context, $studentId, allIndicatorValues(), (int) $context['trimester']->id);
    recordBehaviorValues($context, $studentId, array_map(
        fn ($value): string => $value === 'S' ? 'N' : $value,
        allIndicatorValues(),
    ), (int) $secondPeriod->id);

    $service = app(BehavioralEvaluationService::class);
    $first = $service->consolidateForStudent($studentId, $yearId, (int) $context['trimester']->id);
    $second = $service->consolidateForStudent($studentId, $yearId, (int) $secondPeriod->id);

    expect($first['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[0])
        ->and($second['behavior_description'])->toBe(BehavioralEvaluationService::DESCRIPTIONS[4])
        ->and($first['consolidation']->trimester_id)->toBe((int) $context['trimester']->id)
        ->and($second['consolidation']->trimester_id)->toBe((int) $secondPeriod->id);
});

it('muestra ambos resultados consolidados en el informe anual', function (): void {
    $context = syncContext();
    $student = $context['students']->first();
    createBehavioralSetting((int) $context['year']->id);
    recordBehaviorValues($context, (int) $student->id, allIndicatorValues());

    $behavioral = app(BehavioralEvaluationService::class)
        ->consolidateForStudent((int) $student->id, (int) $context['year']->id);

    $html = view('pdf.student-annual-report', [
        'school' => null,
        'student' => $student,
        'subjectsData' => [],
        'qualSubjectsData' => [[
            'name' => 'Acompañamiento integral en el aula',
            'type' => 'classroom_support',
            'periods' => [['letter' => 'A+'], ['letter' => 'A+'], ['letter' => 'A+']],
            'annualLetter' => 'A+',
        ]],
        'behavioralConsolidation' => $behavioral,
        'attendanceSummary' => ['justified' => 0, 'unjustified' => 0, 'total' => 0],
        'annualSummary' => ['periodAverages' => [null, null, null], 'annualAverage' => null],
        'promotionStatus' => 'Año lectivo en curso',
        'recommendations' => [],
        'gradeName' => '3ero BGU A',
        'levelName' => 'Bachillerato General',
        'gradeId' => $context['grade']->id,
        'yearId' => $context['year']->id,
        'shiftName' => 'Matutina',
        'yearName' => '2026-2027',
        'teacherName' => 'Docente de prueba',
        'formativePercentage' => 70,
        'summativePercentage' => 30,
        'generatedAt' => '15/07/2027 10:00',
    ])->render();

    expect($html)
        ->toContain('Acompañamiento integral en el aula: Promedio final A+')
        ->toContain(BehavioralEvaluationService::DESCRIPTIONS[0])
        ->not->toContain('Recomendaciones para la mejora académica')
        ->not->toContain('No se registran asignaturas cuantitativas con promedio final igual o menor a 6,99');
});
