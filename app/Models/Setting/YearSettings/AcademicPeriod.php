<?php

namespace App\Models\Setting\YearSettings;

use Carbon\CarbonInterface;
use Database\Factories\Setting\YearSettings\AcademicPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $year_id
 * @property string $trimester_name
 * @property string $start_date
 * @property string $end_date
 * @property Carbon|null $exam_start_date
 * @property Carbon|null $exam_end_date
 * @property Carbon|null $grading_open_date
 * @property Carbon|null $grading_close_date
 * @property bool $is_supletorio
 * @property int $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'year_id', 'trimester_name', 'start_date', 'end_date',
    'exam_start_date', 'exam_end_date',
    'grading_open_date', 'grading_close_date', 'is_supletorio', 'status',
])]
class AcademicPeriod extends Model
{
    /** @use HasFactory<AcademicPeriodFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'year_id' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'exam_start_date' => 'date',
            'exam_end_date' => 'date',
            'grading_open_date' => 'date',
            'grading_close_date' => 'date',
            'is_supletorio' => 'boolean',
            'status' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ScolarYear, $this>
     */
    public function year(): BelongsTo
    {
        return $this->belongsTo(ScolarYear::class, 'year_id');
    }

    /**
     * @return HasMany<CalendarEvent, $this>
     */
    public function calendarEvents(): HasMany
    {
        return $this->hasMany(CalendarEvent::class, 'trimester_id');
    }

    public function isInCourse(?CarbonInterface $date = null): bool
    {
        $today = ($date ? Carbon::instance($date)->toDateString() : now()->toDateString());

        return $today >= $this->start_date->toDateString()
            && $today <= $this->end_date->toDateString();
    }

    public function phaseLabel(?CarbonInterface $date = null): string
    {
        $today = ($date ? Carbon::instance($date)->toDateString() : now()->toDateString());

        if ($today < $this->start_date->toDateString()) {
            return 'Próximo';
        }

        if ($today > $this->end_date->toDateString()) {
            return 'Finalizado';
        }

        return 'En curso';
    }

    public function phaseColor(?CarbonInterface $date = null): string
    {
        return match ($this->phaseLabel($date)) {
            'En curso' => 'green',
            'Próximo' => 'blue',
            default => 'zinc',
        };
    }

    public function progressPercentage(?CarbonInterface $date = null): int
    {
        $today = $date ? Carbon::instance($date)->startOfDay() : now()->startOfDay();

        if ($today->toDateString() <= $this->start_date->toDateString()) {
            return 0;
        }

        if ($today->toDateString() >= $this->end_date->toDateString()) {
            return 100;
        }

        $totalDays = max(1, (int) $this->start_date->diffInDays($this->end_date));

        return (int) round($this->start_date->diffInDays($today) / $totalDays * 100);
    }

    /**
     * Próximo hito futuro del periodo (exámenes, calificaciones, fin de clases).
     *
     * @return array{label: string, date: string, days: int}|null
     */
    public function nextMilestone(?CarbonInterface $date = null): ?array
    {
        $today = $date ? Carbon::instance($date)->startOfDay() : now()->startOfDay();

        $milestones = [
            ['label' => 'Inicio de clases', 'value' => $this->start_date],
            ['label' => 'Inicio de exámenes', 'value' => $this->exam_start_date],
            ['label' => 'Fin de exámenes', 'value' => $this->exam_end_date],
            ['label' => 'Apertura de notas', 'value' => $this->grading_open_date],
            ['label' => 'Cierre de notas', 'value' => $this->grading_close_date],
            ['label' => 'Fin de clases', 'value' => $this->end_date],
        ];

        $next = null;

        foreach ($milestones as $milestone) {
            if (! $milestone['value'] instanceof CarbonInterface) {
                continue;
            }

            $milestoneDate = Carbon::instance($milestone['value'])->startOfDay();

            if ($milestoneDate->lt($today)) {
                continue;
            }

            if ($next === null || $milestoneDate->lt($next['dateCarbon'])) {
                $next = [
                    'label' => $milestone['label'],
                    'dateCarbon' => $milestoneDate,
                ];
            }
        }

        if ($next === null) {
            return null;
        }

        return [
            'label' => $next['label'],
            'date' => $next['dateCarbon']->toDateString(),
            'days' => (int) $today->diffInDays($next['dateCarbon']),
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 1;
    }

    public function isGradingOpen(): bool
    {
        if (! $this->grading_open_date || ! $this->grading_close_date) {
            return $this->isActive();
        }

        $now = now()->toDateString();

        return $now >= $this->grading_open_date->toDateString()
            && $now <= $this->grading_close_date->toDateString();
    }

    public function isGradingPast(): bool
    {
        if (! $this->grading_close_date) {
            return ! $this->isActive();
        }

        return now()->toDateString() > $this->grading_close_date->toDateString();
    }
}
