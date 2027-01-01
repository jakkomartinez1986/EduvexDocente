<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\CalendarEventCategory;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarDay;
use App\Models\Setting\YearSettings\CalendarEvent;
use App\Services\AcademicYearService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Servicio de lectura del calendario escolar unificado.
 *
 * Combina hitos derivados de trimestres activos (AcademicPeriod con status=1)
 * con eventos persistidos (calendar_events) sin duplicar almacenamiento de
 * los hitos de periodos. No cachea resultados: las consultas por año/rango
 * están indexadas y se reflejan al instante al guardar eventos o periodos.
 */
class SchoolCalendarService
{
    public function resolveYearId(?int $yearId = null): ?int
    {
        return $yearId ?? app(AcademicYearService::class)->getActiveYearId();
    }

    /**
     * @return Collection<int, AcademicPeriod>
     */
    public function periodsForYear(?int $yearId = null): Collection
    {
        $yearId = $this->resolveYearId($yearId);

        if ($yearId === null) {
            return collect();
        }

        return AcademicPeriod::query()
            ->where('year_id', $yearId)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Items uniformes (arrays con escalares, nunca modelos) dentro de [$from, $to].
     * Solapan si start_date <= $to y end_date >= $from.
     *
     * @param  array<int, string|CalendarEventCategory>|null  $categories  null = todas; [] = ninguna.
     * @return Collection<int, array<string, mixed>>
     */
    public function itemsForRange(
        int $yearId,
        CarbonInterface $from,
        CarbonInterface $to,
        ?array $categories = null,
        ?string $search = null,
    ): Collection {
        $fromStr = $from->toDateString();
        $toStr = $to->toDateString();
        $searchTerm = $search !== null ? mb_strtolower(trim($search)) : null;

        $categoryValues = null;
        if ($categories !== null) {
            $categoryValues = array_values(array_map(
                fn (string|CalendarEventCategory $c): string => $c instanceof CalendarEventCategory ? $c->value : $c,
                $categories,
            ));
        }

        $items = [];

        if ($categoryValues === null || $categoryValues !== []) {
            $events = CalendarEvent::query()
                ->with('trimester:id,trimester_name')
                ->where('year_id', $yearId)
                ->when($categoryValues !== null, fn (Builder $q) => $q->whereIn('category', $categoryValues))
                ->whereDate('start_date', '<=', $toStr)
                ->whereDate('end_date', '>=', $fromStr)
                ->orderBy('start_date')
                ->orderBy('id')
                ->get();

            foreach ($events as $event) {
                $item = self::eventItem($event);

                if (! $this->matchesSearch($item, $searchTerm)) {
                    continue;
                }

                $items[] = $item;
            }

            $periods = AcademicPeriod::query()
                ->where('year_id', $yearId)
                ->where('status', 1)
                ->orderBy('start_date')
                ->orderBy('id')
                ->get();

            foreach ($periods as $period) {
                foreach ($this->periodMilestones($period) as $milestone) {
                    if ($milestone['start_date'] < $fromStr || $milestone['start_date'] > $toStr) {
                        continue;
                    }

                    if ($categoryValues !== null && ! in_array($milestone['category'], $categoryValues, true)) {
                        continue;
                    }

                    if ($searchTerm !== null && $searchTerm !== '' && ! str_contains(mb_strtolower($milestone['full_title']), $searchTerm)) {
                        continue;
                    }

                    $items[] = $milestone;
                }
            }
        }

        return collect($items)->sort(function (array $a, array $b): int {
            if ($a['start_date'] !== $b['start_date']) {
                return $a['start_date'] <=> $b['start_date'];
            }

            if ($a['is_derived'] !== $b['is_derived']) {
                return $a['is_derived'] ? -1 : 1;
            }

            return strcmp($a['title'], $b['title']);
        })->values();
    }

    /**
     * Agrupa los items por cada día (Y-m-d) que cubren dentro del rango visible,
     * de modo que un evento de varios días aparezca en todas sus fechas.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function groupByDate(Collection $items, CarbonInterface $from, CarbonInterface $to): array
    {
        $fromStr = $from->toDateString();
        $toStr = $to->toDateString();
        $grouped = [];

        foreach ($items as $item) {
            $startStr = $item['start_date'] > $fromStr ? $item['start_date'] : $fromStr;
            $endStr = $item['end_date'] < $toStr ? $item['end_date'] : $toStr;

            if ($startStr > $endStr) {
                continue;
            }

            $cursor = CarbonImmutable::parse($startStr);
            $endCursor = CarbonImmutable::parse($endStr);

            while ($cursor->lte($endCursor)) {
                $grouped[$cursor->toDateString()][] = $item;
                $cursor = $cursor->addDay();
            }
        }

        return $grouped;
    }

    /**
     * Días marcados como feriados/no laborables en calendar_days dentro del rango.
     *
     * @return array<string, array{activity: string|null, is_holiday: bool}>
     */
    public function holidaysByDate(int $yearId, CarbonInterface $from, CarbonInterface $to): array
    {
        return CalendarDay::query()
            ->where('year_id', $yearId)
            ->where('is_holiday', true)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['date', 'activity'])
            ->mapWithKeys(fn (CalendarDay $day): array => [
                CarbonImmutable::parse($day->date)->toDateString() => [
                    'activity' => $day->activity,
                    'is_holiday' => true,
                ],
            ])
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function upcomingItems(?int $yearId = null, int $limit = 4, ?CarbonInterface $from = null): Collection
    {
        $yearId = $this->resolveYearId($yearId);

        if ($yearId === null) {
            return collect();
        }

        $today = $from !== null
            ? CarbonImmutable::instance($from)->startOfDay()
            : CarbonImmutable::now()->startOfDay();

        /** @var Collection<int, array<string, mixed>> $upcoming */
        $upcoming = $this->itemsForRange($yearId, $today, $today->addDays(180))
            ->filter(fn (array $item): bool => $item['end_date'] >= $today->toDateString())
            ->take($limit)
            ->values();

        return $upcoming;
    }

    /**
     * Aviso contextual para el dashboard (exámenes en curso o cierre de notas cercano).
     *
     * @return array{tone: string, icon: string, title: string, message: string}|null
     */
    public function contextualAlert(?int $yearId = null, ?CarbonInterface $today = null): ?array
    {
        $yearId = $this->resolveYearId($yearId);

        if ($yearId === null) {
            return null;
        }

        $todayStr = ($today ?? CarbonImmutable::now())->toDateString();

        $periods = AcademicPeriod::query()
            ->where('year_id', $yearId)
            ->where('status', 1)
            ->where('is_supletorio', false)
            ->orderBy('start_date')
            ->get();

        foreach ($periods as $period) {
            if ($period->exam_start_date && $period->exam_end_date) {
                $examStart = $period->exam_start_date->toDateString();
                $examEnd = $period->exam_end_date->toDateString();

                if ($todayStr >= $examStart && $todayStr <= $examEnd) {
                    $examEndDate = CarbonImmutable::parse((string) $period->exam_end_date)->locale('es');

                    return [
                        'tone' => 'amber',
                        'icon' => 'clipboard-document-check',
                        'title' => 'Periodo de exámenes en curso',
                        'message' => sprintf(
                            '%s: exámenes hasta el %s.',
                            $period->trimester_name,
                            $examEndDate instanceof CarbonImmutable ? $examEndDate->translatedFormat('j \\d\\e F') : CarbonImmutable::parse((string) $period->exam_end_date)->translatedFormat('j \\d\\e F'),
                        ),
                    ];
                }
            }

            if ($period->grading_close_date) {
                $closeDate = CarbonImmutable::instance($period->grading_close_date)->startOfDay();
                $todayCarbon = CarbonImmutable::parse($todayStr);
                $openStr = $period->grading_open_date?->toDateString();

                if ($todayStr <= $closeDate->toDateString() && ($openStr === null || $todayStr >= $openStr)) {
                    $daysLeft = (int) $todayCarbon->diffInDays($closeDate);

                    if ($daysLeft <= 7) {
                        $closeDateLocalized = CarbonImmutable::parse($closeDate)->locale('es');

                        return [
                            'tone' => $daysLeft <= 2 ? 'red' : 'amber',
                            'icon' => 'clock',
                            'title' => 'Cierre de calificaciones próximo',
                            'message' => sprintf(
                                '%s cierra el %s (%s).',
                                $period->trimester_name,
                                $closeDateLocalized instanceof CarbonImmutable ? $closeDateLocalized->translatedFormat('j \\d\\e F') : CarbonImmutable::parse($closeDate)->translatedFormat('j \\d\\e F'),
                                $daysLeft === 0 ? 'hoy' : ($daysLeft === 1 ? 'queda 1 día' : "quedan {$daysLeft} días"),
                            ),
                        ];
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function eventItem(CalendarEvent $event): array
    {
        $category = $event->category;

        $start = CarbonImmutable::parse($event->start_date)->toDateString();
        $end = CarbonImmutable::parse($event->end_date)->toDateString();

        $trimester = $event->trimester;
        $trimesterName = $trimester instanceof AcademicPeriod ? $trimester->trimester_name : null;

        return [
            'key' => 'event-'.$event->id,
            'source' => 'event',
            'kind' => 'event',
            'id' => (int) $event->id,
            'title' => $event->title,
            'full_title' => $event->title,
            'subtitle' => $trimesterName ?? '',
            'start_date' => $start,
            'end_date' => $end,
            'is_multiday' => $start !== $end,
            'category' => $category->value,
            'category_label' => $category->label(),
            'chip_classes' => $category->chipClasses(),
            'dot_class' => $category->dotClass(),
            'icon' => $category->icon(),
            'is_non_working' => (bool) $event->is_non_working,
            'trimester_id' => $event->trimester_id !== null ? (int) $event->trimester_id : null,
            'trimester_name' => $trimesterName,
            'description' => $event->description,
            'location' => $event->location,
            'is_derived' => false,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function periodMilestones(AcademicPeriod $period): array
    {
        $candidates = [
            ['kind' => 'period_start', 'label' => 'Inicio de clases', 'value' => $period->start_date, 'category' => CalendarEventCategory::Academic],
            ['kind' => 'period_end', 'label' => 'Fin de clases', 'value' => $period->end_date, 'category' => CalendarEventCategory::Academic],
            ['kind' => 'exam_start', 'label' => 'Inicio de exámenes', 'value' => $period->exam_start_date, 'category' => CalendarEventCategory::Exam],
            ['kind' => 'exam_end', 'label' => 'Fin de exámenes', 'value' => $period->exam_end_date, 'category' => CalendarEventCategory::Exam],
            ['kind' => 'grading_open', 'label' => 'Apertura de notas', 'value' => $period->grading_open_date, 'category' => CalendarEventCategory::Academic],
            ['kind' => 'grading_close', 'label' => 'Cierre de notas', 'value' => $period->grading_close_date, 'category' => CalendarEventCategory::Academic],
        ];

        $result = [];

        foreach ($candidates as $candidate) {
            if ($candidate['value'] === null) {
                continue;
            }

            $date = CarbonImmutable::instance($candidate['value'])->toDateString();
            $category = $candidate['category'];
            $fullTitle = $candidate['label'].' · '.$period->trimester_name;

            $result[] = [
                'key' => 'period-'.$period->id.'-'.$candidate['kind'],
                'source' => 'period',
                'kind' => $candidate['kind'],
                'id' => null,
                'title' => $candidate['label'],
                'full_title' => $fullTitle,
                'subtitle' => $period->trimester_name.($period->is_supletorio ? ' (Supletorio)' : ''),
                'start_date' => $date,
                'end_date' => $date,
                'is_multiday' => false,
                'category' => $category->value,
                'category_label' => $category->label(),
                'chip_classes' => $category->chipClasses(),
                'dot_class' => $category->dotClass(),
                'icon' => $category->icon(),
                'is_non_working' => false,
                'trimester_id' => (int) $period->id,
                'trimester_name' => $period->trimester_name,
                'description' => 'Hito definido en la configuración del periodo '.$period->trimester_name.'.',
                'location' => null,
                'is_derived' => true,
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function matchesSearch(array $item, ?string $searchTerm): bool
    {
        if ($searchTerm === null || $searchTerm === '') {
            return true;
        }

        $haystack = mb_strtolower(
            $item['full_title'].' '.($item['description'] ?? '').' '.($item['location'] ?? '').' '.($item['category_label'] ?? '')
        );

        return str_contains($haystack, $searchTerm);
    }
}
