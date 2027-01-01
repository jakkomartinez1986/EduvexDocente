<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarDay;
use App\Models\Setting\YearSettings\CalendarEvent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Escritura de eventos del calendario y sincronización de días no laborables.
 *
 * Regla de no laborables (decisión de producto):
 * - Un evento con is_non_working=true marca is_holiday=true y
 *   synced_non_working=true en los días DE LUNES A VIERNES que cubre dentro de
 *   calendar_days (creando la fila mínima si no existe o restaurándola si estaba
 *   eliminada por soft delete, porque unique(year_id, date) es global).
 * - Los sábados y domingos no se tocan (ya son no laborables por defecto).
 * - Al quitar el evento, editar su rango/categoría o eliminarlo, solo se revierte
 *   is_holiday=false en los días que este mecanismo marcó (synced_non_working=true)
 *   y que ya no cubre ningún otro evento is_non_working. Los feriados manuales
 *   (synced_non_working=false) jamás se desmarcan.
 * - calendar_days reflejado hace que asistencia y notas sigan funcionando sin
 *   cambiar sus consultas.
 */
class CalendarEventService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CalendarEvent
    {
        return DB::transaction(function () use ($data): CalendarEvent {
            $data = $this->normalizePayload($data);

            $event = new CalendarEvent;
            $event->fill($data);
            $event->save();

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CalendarEvent $event, array $data): CalendarEvent
    {
        return DB::transaction(function () use ($event, $data): CalendarEvent {
            $data = $this->normalizePayload($data, $event);

            $event->fill($data);
            $event->save();

            return $event->fresh();
        });
    }

    public function delete(CalendarEvent $event): void
    {
        DB::transaction(function () use ($event): void {
            $event->delete();
        });
    }

    /**
     * Sincroniza is_holiday en calendar_days para un rango de fechas inclusive.
     */
    public function syncNonWorkingRange(int $yearId, string $from, string $to): void
    {
        if ($from === '' || $to === '') {
            return;
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $cursor = CarbonImmutable::parse($from);
        $endCursor = CarbonImmutable::parse($to);

        $existingDays = CalendarDay::withTrashed()
            ->where('year_id', $yearId)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->get()
            ->keyBy(fn (CalendarDay $day): string => CarbonImmutable::parse($day->date)->toDateString());

        $nonWorkingEvents = CalendarEvent::query()
            ->where('year_id', $yearId)
            ->where('is_non_working', true)
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->orderBy('start_date')
            ->get();

        $periods = null;

        while ($cursor->lte($endCursor)) {
            $dateStr = $cursor->toDateString();

            if ($cursor->dayOfWeekIso >= 6) {
                $cursor = $cursor->addDay();

                continue;
            }

            $covering = $nonWorkingEvents->first(
                fn (CalendarEvent $event): bool => $dateStr >= CarbonImmutable::parse($event->start_date)->toDateString()
                    && $dateStr <= CarbonImmutable::parse($event->end_date)->toDateString()
            );

            $existing = $existingDays->get($dateStr);

            if ($covering !== null) {
                if ($existing !== null) {
                    $wasManualHoliday = (bool) $existing->is_holiday && ! (bool) $existing->synced_non_working;

                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    $existing->is_holiday = true;

                    if (! $wasManualHoliday) {
                        $existing->synced_non_working = true;
                    }

                    if (blank($existing->activity)) {
                        $existing->activity = $covering->title;
                    }

                    if ($existing->trimester_id === null) {
                        $periods ??= $this->yearPeriods($yearId);
                        $trimester = $this->matchPeriod($periods, $dateStr);
                        $existing->trimester_id = $trimester?->id;
                        $existing->period = $trimester !== null ? mb_substr($trimester->trimester_name, 0, 20) : null;
                    }

                    if ($existing->isDirty()) {
                        $existing->save();
                    }
                } else {
                    $periods ??= $this->yearPeriods($yearId);
                    $trimester = $this->matchPeriod($periods, $dateStr);

                    $monthLocalized = $cursor->locale('es');

                    CalendarDay::create([
                        'year_id' => $yearId,
                        'trimester_id' => $trimester?->id,
                        'period' => $trimester !== null ? mb_substr($trimester->trimester_name, 0, 20) : null,
                        'date' => $dateStr,
                        'month_name' => mb_strtoupper($monthLocalized instanceof CarbonImmutable ? $monthLocalized->translatedFormat('F') : $cursor->translatedFormat('F')),
                        'day_name' => $this->dayName($cursor->dayOfWeekIso),
                        'week' => $cursor->weekOfYear,
                        'day_number' => $cursor->day,
                        'activity' => $covering->title,
                        'is_holiday' => true,
                        'synced_non_working' => true,
                    ]);
                }
            } elseif ($existing !== null && ! $existing->trashed() && $existing->synced_non_working) {
                $existing->is_holiday = false;
                $existing->synced_non_working = false;
                $existing->save();
            }

            $cursor = $cursor->addDay();
        }
    }

    public function findTrimesterForDate(int $yearId, ?string $date): ?AcademicPeriod
    {
        if ($date === null || $date === '') {
            return null;
        }

        return $this->matchPeriod($this->yearPeriods($yearId), $date);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data, ?CalendarEvent $current = null): array
    {
        if (array_key_exists('start_date', $data) && empty($data['end_date'])) {
            $data['end_date'] = $data['start_date'];
        }

        $currentYearId = $current instanceof CalendarEvent ? $current->year_id : 0;
        $yearId = (int) ($data['year_id'] ?? $currentYearId);
        $startValue = $data['start_date'] ?? $current?->start_date;
        $startDate = $startValue instanceof CarbonInterface
            ? $startValue->toDateString()
            : (is_string($startValue) && $startValue !== '' ? $startValue : null);

        if ($yearId > 0 && empty($data['trimester_id']) && $startDate !== null) {
            $trimester = $this->findTrimesterForDate($yearId, $startDate);
            $data['trimester_id'] = $trimester instanceof AcademicPeriod ? $trimester->id : null;
        }

        return $data;
    }

    /**
     * @return Collection<int, AcademicPeriod>
     */
    private function yearPeriods(int $yearId): Collection
    {
        return AcademicPeriod::query()
            ->where('year_id', $yearId)
            ->orderBy('is_supletorio')
            ->orderBy('start_date')
            ->get();
    }

    /**
     * @param  Collection<int, AcademicPeriod>  $periods
     */
    private function matchPeriod(Collection $periods, string $date): ?AcademicPeriod
    {
        return $periods->first(
            fn (AcademicPeriod $period): bool => $date >= $period->start_date->toDateString()
                && $date <= $period->end_date->toDateString()
        );
    }

    private function dayName(int $dayOfWeekIso): string
    {
        return match ($dayOfWeekIso) {
            1 => 'LUNES',
            2 => 'MARTES',
            3 => 'MIERCOLES',
            4 => 'JUEVES',
            5 => 'VIERNES',
            6 => 'SABADO',
            default => 'DOMINGO',
        };
    }
}
