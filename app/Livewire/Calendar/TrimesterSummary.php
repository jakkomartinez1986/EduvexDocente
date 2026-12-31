<?php

declare(strict_types=1);

namespace App\Livewire\Calendar;

use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Services\Academic\SchoolCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Component;

class TrimesterSummary extends Component
{
    public ?int $yearId = null;

    public bool $expanded = false;

    public function mount(?int $yearId = null): void
    {
        $this->yearId = app(SchoolCalendarService::class)->resolveYearId($yearId);
    }

    public function toggleExpanded(): void
    {
        $this->expanded = ! $this->expanded;
    }

    public function canManage(): bool
    {
        return (bool) auth()->user()?->hasRole(['SUPER-ADMIN', 'ADMIN']);
    }

    public function render(): View
    {
        $service = app(SchoolCalendarService::class);
        $yearId = $service->resolveYearId($this->yearId);
        $today = CarbonImmutable::now()->startOfDay();

        $periodModels = $yearId !== null ? $service->periodsForYear($yearId) : collect();

        $periods = $periodModels
            ->reject(fn (AcademicPeriod $period): bool => (bool) $period->is_supletorio)
            ->map(fn (AcademicPeriod $period): array => $this->mapPeriod($period, $today))
            ->values()
            ->all();

        $supletorioPeriods = $periodModels
            ->filter(fn (AcademicPeriod $period): bool => (bool) $period->is_supletorio)
            ->map(fn (AcademicPeriod $period): array => $this->mapPeriod($period, $today))
            ->values()
            ->all();

        $upcoming = $yearId !== null
            ? $service->upcomingItems($yearId, 4, $today)->map(fn (array $item): array => [
                ...$item,
                'date_label' => $this->itemDateLabel($item),
            ])->all()
            : [];

        return view('livewire.calendar.trimester-summary', [
            'hasYear' => $yearId !== null,
            'yearName' => $yearId !== null ? ScolarYear::query()->whereKey($yearId)->value('year_name') : null,
            'periods' => $periods,
            'supletorioPeriods' => $supletorioPeriods,
            'upcoming' => $upcoming,
            'alert' => $yearId !== null ? $service->contextualAlert($yearId, $today) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapPeriod(AcademicPeriod $period, CarbonImmutable $today): array
    {
        $milestone = $period->nextMilestone($today);
        [$gradingLabel, $gradingState, $gradingColor] = $this->gradingWindow($period, $today);

        $examLabel = 'Por definir';
        if ($period->exam_start_date && $period->exam_end_date) {
            $examLabel = $this->rangeLabel(
                CarbonImmutable::parse($period->exam_start_date)->toDateString(),
                CarbonImmutable::parse($period->exam_end_date)->toDateString(),
            );
        } elseif ($period->exam_start_date) {
            $examLabel = 'Desde '.$this->formatEs(CarbonImmutable::parse($period->exam_start_date), 'j \\d\\e M Y');
        }

        return [
            'id' => (int) $period->id,
            'name' => $period->trimester_name,
            'range_label' => $this->rangeLabel(
                CarbonImmutable::parse($period->start_date)->toDateString(),
                CarbonImmutable::parse($period->end_date)->toDateString(),
            ),
            'start_label' => $this->formatEs(CarbonImmutable::parse($period->start_date), 'j \\d\\e M'),
            'end_label' => $this->formatEs(CarbonImmutable::parse($period->end_date), 'j \\d\\e M Y'),
            'phase_label' => $period->phaseLabel($today),
            'phase_color' => $period->phaseColor($today),
            'in_course' => $period->isInCourse($today),
            'progress' => $period->progressPercentage($today),
            'milestone' => $milestone,
            'milestone_date_label' => $milestone !== null
                ? $this->formatEs(CarbonImmutable::parse((string) $milestone['date']), 'j \\d\\e M')
                : null,
            'exam_label' => $examLabel,
            'grading_label' => $gradingLabel,
            'grading_state' => $gradingState,
            'grading_color' => $gradingColor,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function gradingWindow(AcademicPeriod $period, CarbonImmutable $today): array
    {
        if (! $period->grading_open_date || ! $period->grading_close_date) {
            return ['Sin fechas configuradas', 'Por definir', 'zinc'];
        }

        $openStr = CarbonImmutable::parse($period->grading_open_date)->toDateString();
        $closeStr = CarbonImmutable::parse($period->grading_close_date)->toDateString();
        $todayStr = $today->toDateString();
        $label = $this->rangeLabel($openStr, $closeStr);

        if ($todayStr < $openStr) {
            return [$label, 'Próximo', 'blue'];
        }

        if ($todayStr > $closeStr) {
            return [$label, 'Cerrado', 'zinc'];
        }

        return [$label, 'Abierto', 'green'];
    }

    private function rangeLabel(string $start, string $end): string
    {
        $startDate = CarbonImmutable::parse($start);
        $endDate = CarbonImmutable::parse($end);

        if ($start === $end) {
            return $this->formatEs($startDate, 'j \\d\\e M Y');
        }

        return $this->formatEs($startDate, 'j M').' - '.$this->formatEs($endDate, 'j M Y');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemDateLabel(array $item): string
    {
        $start = CarbonImmutable::parse((string) $item['start_date']);

        if (! ($item['is_multiday'] ?? false)) {
            return $this->formatEs($start, 'j M');
        }

        return $this->formatEs($start, 'j M').' - '.$this->formatEs(CarbonImmutable::parse((string) $item['end_date']), 'j M');
    }

    private function formatEs(CarbonImmutable $date, string $format): string
    {
        $localized = $date->locale('es');

        return $localized instanceof CarbonImmutable ? $localized->translatedFormat($format) : $date->translatedFormat($format);
    }
}
