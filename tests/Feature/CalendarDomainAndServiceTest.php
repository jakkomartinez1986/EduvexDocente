<?php

declare(strict_types=1);

use App\Enums\CalendarEventCategory;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarDay;
use App\Models\Setting\YearSettings\CalendarEvent;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Services\Academic\SchoolCalendarService;
use App\Services\AcademicYearService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::forget(AcademicYearService::cacheKey());
});

it('expone etiquetas, iconos y opciones válidas por cada categoría del enum', function (): void {
    expect(CalendarEventCategory::cases())->toHaveCount(8)
        ->and(CalendarEventCategory::options())->toHaveCount(8)
        ->and(CalendarEventCategory::Academic->label())->toBe('Académica')
        ->and(CalendarEventCategory::PublicHoliday->label())->toBe('Feriado')
        ->and(CalendarEventCategory::PublicHoliday->isHolidayLike())->toBeTrue()
        ->and(CalendarEventCategory::Exam->isHolidayLike())->toBeFalse();

    foreach (CalendarEventCategory::cases() as $category) {
        expect($category->chipClasses())->not->toBeEmpty()
            ->and($category->dotClass())->not->toBeEmpty()
            ->and($category->icon())->not->toBeEmpty()
            ->and(CalendarEventCategory::options())->toHaveKey($category->value, $category->label());
    }
});

it('resuelve categorías desde texto de Excel con tildes y sinónimos', function (string $input, CalendarEventCategory $expected): void {
    expect(CalendarEventCategory::fromInput($input))->toBe($expected);
})->with([
    'Académica' => ['academic', CalendarEventCategory::Academic],
    'exámenes label' => ['Exámenes', CalendarEventCategory::Exam],
    'exam value' => ['exam', CalendarEventCategory::Exam],
    'examen sinónimo' => ['examen', CalendarEventCategory::Exam],
    'Proyecto' => ['Proyecto', CalendarEventCategory::Project],
    'Proyecto técnico' => ['Proyecto técnico', CalendarEventCategory::TechnicalProject],
    'technical_project' => ['technical_project', CalendarEventCategory::TechnicalProject],
    'Feria distrital' => ['Feria distrital', CalendarEventCategory::Fair],
    'Feria corta' => ['Feria', CalendarEventCategory::Fair],
    'Fiesta institucional' => ['Fiesta institucional', CalendarEventCategory::InstitutionalHoliday],
    'Feriado' => ['Feriado', CalendarEventCategory::PublicHoliday],
    'FERIADOS' => ['FERIADOS', CalendarEventCategory::PublicHoliday],
    'holiday' => ['public holiday', CalendarEventCategory::PublicHoliday],
    'Otro' => ['Otro', CalendarEventCategory::Other],
]);

it('rechaza categorías desconocidas en fromInput', function (): void {
    expect(CalendarEventCategory::fromInput('no-existe'))->toBeNull()
        ->and(CalendarEventCategory::fromInput(''))->toBeNull();
});

it('guarda end_date por defecto igual a start_date y castea category y soft deletes', function (): void {
    $year = ScolarYear::factory()->create();

    $event = CalendarEvent::query()->create([
        'year_id' => $year->id,
        'title' => 'Jornada de refuerzo',
        'category' => CalendarEventCategory::Academic->value,
        'start_date' => '2026-10-12',
    ]);

    $fresh = $event->fresh();

    expect($fresh->end_date)->toBeInstanceOf(CarbonInterface::class)
        ->and($fresh->end_date->toDateString())->toBe('2026-10-12')
        ->and($fresh->start_date->toDateString())->toBe('2026-10-12')
        ->and($fresh->category)->toBe(CalendarEventCategory::Academic)
        ->and($fresh->is_non_working)->toBeFalse();

    $event->delete();
    expect(CalendarEvent::query()->find($event->id))->toBeNull()
        ->and(CalendarEvent::withTrashed()->find($event->id))->not->toBeNull();

    $event->restore();
    expect(CalendarEvent::query()->find($event->id))->not->toBeNull();
});

it('relaciona eventos con año lectivo y periodo académico', function (): void {
    $year = ScolarYear::factory()->create();
    $period = AcademicPeriod::factory()->create(['year_id' => $year->id]);
    $event = CalendarEvent::factory()->forPeriod($period)->create();

    expect($period->calendarEvents()->pluck('id')->all())->toBe([$event->id])
        ->and($year->calendarEvents()->pluck('id')->all())->toBe([$event->id])
        ->and($event->trimester->id)->toBe($period->id)
        ->and($event->year->id)->toBe($year->id);
});

it('calcula helpers de fase, progreso y próximo hito usando CarbonImmutable de los casts', function (): void {
    $period = AcademicPeriod::factory()->create([
        'start_date' => '2026-09-01',
        'end_date' => '2026-11-30',
        'exam_start_date' => '2026-11-10',
        'exam_end_date' => '2026-11-14',
        'grading_open_date' => '2026-09-01',
        'grading_close_date' => '2026-12-05',
        'status' => 1,
    ]);

    expect($period->start_date)->toBeInstanceOf(CarbonInterface::class)
        ->and($period->isInCourse(CarbonImmutable::parse('2026-10-10')))->toBeTrue()
        ->and($period->isInCourse(CarbonImmutable::parse('2026-08-31')))->toBeFalse()
        ->and($period->phaseLabel(CarbonImmutable::parse('2026-08-31')))->toBe('Próximo')
        ->and($period->phaseLabel(CarbonImmutable::parse('2026-10-10')))->toBe('En curso')
        ->and($period->phaseLabel(CarbonImmutable::parse('2026-12-01')))->toBe('Finalizado')
        ->and($period->phaseColor(CarbonImmutable::parse('2026-10-10')))->toBe('green')
        ->and($period->progressPercentage(CarbonImmutable::parse('2026-08-01')))->toBe(0)
        ->and($period->progressPercentage(CarbonImmutable::parse('2026-12-31')))->toBe(100);

    $midProgress = $period->progressPercentage(CarbonImmutable::parse('2026-10-16'));
    expect($midProgress)->toBeGreaterThan(30)->toBeLessThan(70);

    $milestone = $period->nextMilestone(CarbonImmutable::parse('2026-11-01'));
    expect($milestone)->toBe(['label' => 'Inicio de exámenes', 'date' => '2026-11-10', 'days' => 9])
        ->and($period->nextMilestone(CarbonImmutable::parse('2026-12-31')))->toBeNull();
});

function calendarServiceSeed(): array
{
    $year = ScolarYear::factory()->active()->create(['year_name' => '2026']);
    Cache::forget(AcademicYearService::cacheKey());

    $period = AcademicPeriod::factory()->create([
        'year_id' => $year->id,
        'trimester_name' => 'Primer Trimestre Activo',
        'start_date' => '2026-10-01',
        'end_date' => '2026-10-30',
        'grading_open_date' => '2026-10-02',
        'grading_close_date' => '2026-10-31',
        'exam_start_date' => '2026-10-20',
        'exam_end_date' => '2026-10-22',
        'status' => 1,
    ]);

    $inactivePeriod = AcademicPeriod::factory()->inactive()->create([
        'year_id' => $year->id,
        'trimester_name' => 'Periodo Inactivo Oculto',
        'start_date' => '2026-10-05',
        'end_date' => '2026-10-25',
        'exam_start_date' => '2026-10-10',
        'exam_end_date' => '2026-10-12',
    ]);

    $otherYear = ScolarYear::factory()->create(['year_name' => '2025']);

    $multiDay = CalendarEvent::factory()->create([
        'year_id' => $year->id,
        'trimester_id' => $period->id,
        'title' => 'Feria de Ciencias Regional',
        'category' => CalendarEventCategory::Fair->value,
        'start_date' => '2026-10-14',
        'end_date' => '2026-10-16',
        'location' => 'Cancha Principal',
        'is_non_working' => false,
    ]);

    $holiday = CalendarEvent::factory()->create([
        'year_id' => $year->id,
        'title' => 'Descanso por Festividad',
        'category' => CalendarEventCategory::PublicHoliday->value,
        'start_date' => '2026-10-15',
        'end_date' => '2026-10-15',
        'is_non_working' => false,
    ]);

    CalendarEvent::factory()->create([
        'year_id' => $otherYear->id,
        'title' => 'Evento de otro año',
        'start_date' => '2026-10-14',
        'end_date' => '2026-10-14',
    ]);

    return compact('year', 'period', 'inactivePeriod', 'otherYear', 'multiDay', 'holiday');
}

it('combina eventos e hitos solo de periodos activos del año indicado y filtra por solapamiento', function (): void {
    $ctx = calendarServiceSeed();
    $service = app(SchoolCalendarService::class);

    $allMonth = $service->itemsForRange($ctx['year']->id, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'));
    $monthTitles = $allMonth->pluck('full_title');

    expect($monthTitles)->toContain('Feria de Ciencias Regional')
        ->and($monthTitles)->toContain('Descanso por Festividad')
        ->and($monthTitles)->toContain('Inicio de clases · Primer Trimestre Activo')
        ->and($monthTitles)->toContain('Inicio de exámenes · Primer Trimestre Activo')
        ->and($monthTitles)->toContain('Fin de exámenes · Primer Trimestre Activo')
        ->and($monthTitles)->toContain('Fin de clases · Primer Trimestre Activo')
        ->and($monthTitles)->toContain('Apertura de notas · Primer Trimestre Activo')
        ->and($monthTitles)->toContain('Cierre de notas · Primer Trimestre Activo')
        ->and($monthTitles)->not->toContain('Evento de otro año');

    foreach ($allMonth as $item) {
        expect($item['full_title'])->not->toContain('Periodo Inactivo Oculto');
    }

    $from10 = $service->itemsForRange($ctx['year']->id, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-31'));
    $from10Titles = $from10->pluck('full_title');
    expect($from10Titles)->toContain('Feria de Ciencias Regional')
        ->and($from10Titles)->not->toContain('Inicio de clases · Primer Trimestre Activo')
        ->and($from10Titles)->not->toContain('Apertura de notas · Primer Trimestre Activo');

    $onDay15 = $service->itemsForRange($ctx['year']->id, CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-15'));
    expect($onDay15->pluck('title'))->toContain('Feria de Ciencias Regional')
        ->toContain('Descanso por Festividad');

    $outsideMonth = $service->itemsForRange($ctx['year']->id, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-13'));
    expect($outsideMonth->pluck('title'))->not->toContain('Feria de Ciencias Regional');
});

it('agrupa items multi-día en cada fecha cubierta dentro del rango visible', function (): void {
    $ctx = calendarServiceSeed();
    $service = app(SchoolCalendarService::class);

    $items = $service->itemsForRange($ctx['year']->id, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-17'));
    $grouped = $service->groupByDate($items, CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-16'));

    expect($grouped)->toHaveKeys(['2026-10-15', '2026-10-16'])
        ->and($grouped)->not->toHaveKey('2026-10-14')
        ->and(collect($grouped['2026-10-15'])->pluck('title'))->toContain('Feria de Ciencias Regional')
        ->and(collect($grouped['2026-10-16'])->pluck('title'))->toContain('Feria de Ciencias Regional');
});

it('aplica filtros de categorías (null, vacío, subconjunto) y búsqueda textual', function (): void {
    $ctx = calendarServiceSeed();
    $service = app(SchoolCalendarService::class);
    $from = CarbonImmutable::parse('2026-10-01');
    $to = CarbonImmutable::parse('2026-10-31');

    expect($service->itemsForRange($ctx['year']->id, $from, $to, []))->toBeEmpty();

    $onlyExams = $service->itemsForRange($ctx['year']->id, $from, $to, ['exam']);
    expect($onlyExams)->not->toBeEmpty()
        ->and($onlyExams->pluck('category')->unique()->all())->toBe(['exam']);

    $searched = $service->itemsForRange($ctx['year']->id, $from, $to, null, 'feria de CIENCIAS');
    expect($searched)->toHaveCount(1)
        ->and($searched->first()['title'])->toBe('Feria de Ciencias Regional');

    $byLocation = $service->itemsForRange($ctx['year']->id, $from, $to, null, 'cancha principal');
    expect($byLocation)->toHaveCount(1)
        ->and($byLocation->first()['title'])->toBe('Feria de Ciencias Regional');
});

it('devuelve solo días feriados no eliminados y próximos items en la ventana esperada', function (): void {
    $ctx = calendarServiceSeed();
    $service = app(SchoolCalendarService::class);

    CalendarDay::factory()->create(['year_id' => $ctx['year']->id, 'date' => '2026-10-05', 'is_holiday' => true, 'activity' => 'Feriado manual']);
    CalendarDay::factory()->create(['year_id' => $ctx['year']->id, 'date' => '2026-10-06', 'is_holiday' => false]);
    $trashedDay = CalendarDay::factory()->create(['year_id' => $ctx['year']->id, 'date' => '2026-10-07', 'is_holiday' => true]);
    $trashedDay->delete();

    $holidays = $service->holidaysByDate($ctx['year']->id, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'));
    expect($holidays)->toHaveKey('2026-10-05')
        ->not->toHaveKey('2026-10-06')
        ->not->toHaveKey('2026-10-07');

    $upcoming = $service->upcomingItems($ctx['year']->id, 2, CarbonImmutable::parse('2026-10-15'));
    expect($upcoming)->toHaveCount(2);
    foreach ($upcoming as $item) {
        expect($item['end_date'])->toBeGreaterThanOrEqual('2026-10-15');
    }

    expect($service->resolveYearId())->toBe($ctx['year']->id)
        ->and($service->resolveYearId($ctx['otherYear']->id))->toBe($ctx['otherYear']->id);
});

it('genera avisos contextuales de exámenes en curso y cierre de calificaciones cercano', function (): void {
    $ctx = calendarServiceSeed();
    $service = app(SchoolCalendarService::class);

    $examAlert = $service->contextualAlert($ctx['year']->id, CarbonImmutable::parse('2026-10-21'));
    expect($examAlert)->not->toBeNull()
        ->and($examAlert['title'])->toBe('Periodo de exámenes en curso')
        ->and($examAlert['tone'])->toBe('amber');

    $closeRed = $service->contextualAlert($ctx['year']->id, CarbonImmutable::parse('2026-10-29'));
    expect($closeRed['title'])->toBe('Cierre de calificaciones próximo')
        ->and($closeRed['tone'])->toBe('red');

    $closeAmber = $service->contextualAlert($ctx['year']->id, CarbonImmutable::parse('2026-10-26'));
    expect($closeAmber['title'])->toBe('Cierre de calificaciones próximo')
        ->and($closeAmber['tone'])->toBe('amber');

    expect($service->contextualAlert($ctx['year']->id, CarbonImmutable::parse('2026-10-05')))->toBeNull();
});
