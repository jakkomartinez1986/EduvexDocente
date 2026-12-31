<?php

declare(strict_types=1);

use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarDay;
use App\Models\Setting\YearSettings\CalendarEvent;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Services\Academic\CalendarEventService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

function syncMonday(): CarbonImmutable
{
    return CarbonImmutable::now()->next(CarbonInterface::MONDAY)->startOfDay();
}

function findDay(int $yearId, CarbonImmutable $date): ?CalendarDay
{
    return CalendarDay::query()->where('year_id', $yearId)->whereDate('date', $date->toDateString())->first();
}

it('marca días de lunes a viernes como feriados sincronizados al crear un evento no laborable', function (): void {
    $year = ScolarYear::factory()->create();
    $trimester = AcademicPeriod::factory()->create([
        'year_id' => $year->id,
        'trimester_name' => 'Primer Trimestre',
        'start_date' => syncMonday()->subDays(60)->toDateString(),
        'end_date' => syncMonday()->addDays(120)->toDateString(),
    ]);

    $monday = syncMonday();

    $event = CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Cierre institucional',
        'start_date' => $monday->toDateString(),
        'end_date' => $monday->addDays(2)->toDateString(),
    ]);

    foreach ([0, 1, 2] as $offset) {
        $day = findDay($year->id, $monday->addDays($offset));
        expect($day)->not->toBeNull()
            ->and((bool) $day->is_holiday)->toBeTrue()
            ->and((bool) $day->synced_non_working)->toBeTrue()
            ->and($day->activity)->toBe('Cierre institucional');
    }

    expect(findDay($year->id, $monday)->day_name)->toBe('LUNES')
        ->and(findDay($year->id, $monday->addDays(2))->day_name)->toBe('MIERCOLES')
        ->and(findDay($year->id, $monday->addDays(1))->trimester_id)->toBe($trimester->id);

    expect($event->fresh()->start_date->toDateString())->toBe($monday->toDateString());
});

it('no crea ni modifica filas de sábado y domingo al abarcar un fin de semana', function (): void {
    $year = ScolarYear::factory()->create();
    $monday = syncMonday();
    $friday = $monday->addDays(4);
    $saturday = $monday->addDays(5);
    $sunday = $monday->addDays(6);
    $nextMonday = $monday->addDays(7);

    CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Semana de cierre especial',
        'start_date' => $friday->toDateString(),
        'end_date' => $nextMonday->toDateString(),
    ]);

    expect(findDay($year->id, $friday)?->is_holiday)->toBeTrue()
        ->and(findDay($year->id, $nextMonday)?->is_holiday)->toBeTrue()
        ->and(findDay($year->id, $saturday))->toBeNull()
        ->and(findDay($year->id, $sunday))->toBeNull();

    $manualSaturday = CalendarDay::factory()->create([
        'year_id' => $year->id,
        'date' => $saturday->toDateString(),
        'is_holiday' => false,
    ]);

    app(CalendarEventService::class)->syncNonWorkingRange($year->id, $friday->toDateString(), $nextMonday->toDateString());

    expect($manualSaturday->fresh()->is_holiday)->toBeFalse();
});

it('restaura filas eliminadas por soft delete sin violar unique(year_id, date)', function (): void {
    $year = ScolarYear::factory()->create();
    $tuesday = syncMonday()->addDay();

    $existing = CalendarDay::factory()->create([
        'year_id' => $year->id,
        'date' => $tuesday->toDateString(),
        'is_holiday' => false,
        'activity' => 'Actividad previa',
    ]);
    $existing->delete();

    CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Feriado sobre fila borrada',
        'start_date' => $tuesday->toDateString(),
        'end_date' => $tuesday->toDateString(),
    ]);

    $restored = CalendarDay::withTrashed()->where('year_id', $year->id)->whereDate('date', $tuesday->toDateString())->get();

    expect($restored)->toHaveCount(1)
        ->and($restored->first()->trashed())->toBeFalse()
        ->and((bool) $restored->first()->is_holiday)->toBeTrue()
        ->and((bool) $restored->first()->synced_non_working)->toBeTrue()
        ->and($restored->first()->activity)->toBe('Actividad previa');
});

it('nunca desmarca un feriado manual preexistente aunque coincida con un evento sincronizado', function (): void {
    $year = ScolarYear::factory()->create();
    $wednesday = syncMonday()->addDays(2);

    $manualHoliday = CalendarDay::factory()->create([
        'year_id' => $year->id,
        'date' => $wednesday->toDateString(),
        'is_holiday' => true,
        'synced_non_working' => false,
        'activity' => 'Feriado manual original',
    ]);

    $event = CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Evento sobre feriado manual',
        'start_date' => $wednesday->toDateString(),
        'end_date' => $wednesday->toDateString(),
    ]);

    $manualHoliday->refresh();
    expect((bool) $manualHoliday->is_holiday)->toBeTrue()
        ->and((bool) $manualHoliday->synced_non_working)->toBeFalse()
        ->and($manualHoliday->activity)->toBe('Feriado manual original');

    $event->delete();

    $manualHoliday->refresh();
    expect((bool) $manualHoliday->is_holiday)->toBeTrue()
        ->and((bool) $manualHoliday->synced_non_working)->toBeFalse();
});

it('revertir al editar el rango solo desmarca los días que fueron sincronizados', function (): void {
    $year = ScolarYear::factory()->create();
    $monday = syncMonday();

    $manualMonday = CalendarDay::factory()->create([
        'year_id' => $year->id,
        'date' => $monday->toDateString(),
        'is_holiday' => true,
        'synced_non_working' => false,
        'activity' => 'Manual lunes',
    ]);

    $event = CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Evento móvil',
        'start_date' => $monday->toDateString(),
        'end_date' => $monday->addDays(1)->toDateString(),
    ]);

    expect(findDay($year->id, $monday->addDay())->is_holiday)->toBeTrue();

    $newStart = $monday->addWeek();
    app(CalendarEventService::class)->update($event, [
        'start_date' => $newStart->toDateString(),
        'end_date' => $newStart->addDay()->toDateString(),
    ]);

    $oldTuesday = findDay($year->id, $monday->addDay());
    expect((bool) $oldTuesday->is_holiday)->toBeFalse()
        ->and((bool) $oldTuesday->synced_non_working)->toBeFalse();

    $manualMonday->refresh();
    expect((bool) $manualMonday->is_holiday)->toBeTrue()
        ->and((bool) $manualMonday->synced_non_working)->toBeFalse();

    expect((bool) findDay($year->id, $newStart)->is_holiday)->toBeTrue()
        ->and((bool) findDay($year->id, $newStart->addDay())->is_holiday)->toBeTrue();
});

it('revierte solo cuando se desmarca is_non_working, se borra y reaplica al restaurar', function (): void {
    $year = ScolarYear::factory()->create();
    $monday = syncMonday();

    $event = CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Jornada cívica',
        'start_date' => $monday->toDateString(),
        'end_date' => $monday->toDateString(),
    ]);

    expect(findDay($year->id, $monday)->is_holiday)->toBeTrue();

    $event->is_non_working = false;
    $event->save();

    expect((bool) findDay($year->id, $monday)->is_holiday)->toBeFalse()
        ->and((bool) findDay($year->id, $monday)->synced_non_working)->toBeFalse();

    $event->is_non_working = true;
    $event->save();
    expect(findDay($year->id, $monday)->is_holiday)->toBeTrue();

    $event->delete();
    expect((bool) findDay($year->id, $monday)->is_holiday)->toBeFalse();

    $event->restore();
    expect((bool) findDay($year->id, $monday)->is_holiday)->toBeTrue();
});

it('mantiene el feriado mientras otro evento no laborable siga cubriendo el mismo día', function (): void {
    $year = ScolarYear::factory()->create();
    $thursday = syncMonday()->addDays(3);

    $first = CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Primer evento',
        'start_date' => $thursday->toDateString(),
        'end_date' => $thursday->toDateString(),
    ]);
    $second = CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $year->id,
        'title' => 'Segundo evento',
        'start_date' => $thursday->toDateString(),
        'end_date' => $thursday->toDateString(),
    ]);

    $first->delete();
    expect(findDay($year->id, $thursday)->is_holiday)->toBeTrue();

    $second->delete();
    expect(findDay($year->id, $thursday)->is_holiday)->toBeFalse();
});

it('al cambiar year_id limpia los feriados sincronizados del año anterior y marca en el nuevo', function (): void {
    $oldYear = ScolarYear::factory()->create();
    $newYear = ScolarYear::factory()->create();
    $monday = syncMonday();

    $event = CalendarEvent::factory()->nonWorking()->create([
        'year_id' => $oldYear->id,
        'title' => 'Traslado de año',
        'start_date' => $monday->toDateString(),
        'end_date' => $monday->toDateString(),
    ]);

    expect(findDay($oldYear->id, $monday)->is_holiday)->toBeTrue();

    $event->year_id = $newYear->id;
    $event->save();

    expect((bool) findDay($oldYear->id, $monday)->is_holiday)->toBeFalse()
        ->and((bool) findDay($oldYear->id, $monday)->synced_non_working)->toBeFalse()
        ->and(findDay($newYear->id, $monday)->is_holiday)->toBeTrue();
});

it('asigna trimester_id y end_date automáticamente al crear vía servicio cuando no se especifican', function (): void {
    $year = ScolarYear::factory()->create();
    $monday = syncMonday();
    $period = AcademicPeriod::factory()->create([
        'year_id' => $year->id,
        'start_date' => $monday->subDays(5)->toDateString(),
        'end_date' => $monday->addDays(60)->toDateString(),
    ]);

    $event = app(CalendarEventService::class)->create([
        'year_id' => $year->id,
        'title' => 'Jornada auto',
        'category' => 'academic',
        'start_date' => $monday->toDateString(),
    ]);

    expect($event->trimester_id)->toBe($period->id)
        ->and($event->end_date->toDateString())->toBe($monday->toDateString());
});
