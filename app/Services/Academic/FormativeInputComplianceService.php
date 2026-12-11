<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\Academic\GradeBook\Summaries\Subjects\Activity;
use App\Models\Setting\EducationalSettings\FormativeInputPolicy;
use App\Models\Setting\EducationalSettings\FormativeInputPolicyRange;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class FormativeInputComplianceService
{
    /** @var list<array{min_weekly_hours:int,max_weekly_hours:int|null,min_formative_inputs:int}> */
    public const DEFAULT_RANGES = [
        ['min_weekly_hours' => 1, 'max_weekly_hours' => 3, 'min_formative_inputs' => 3],
        ['min_weekly_hours' => 4, 'max_weekly_hours' => 5, 'min_formative_inputs' => 5],
        ['min_weekly_hours' => 6, 'max_weekly_hours' => null, 'min_formative_inputs' => 9],
    ];

    public function resolvePolicyForYear(int $yearId, ?Carbon $asOf = null): ?FormativeInputPolicy
    {
        $asOfDate = ($asOf ?? now())->toDateString();

        $policy = FormativeInputPolicy::query()
            ->where('year_id', $yearId)
            ->where('is_active', true)
            ->where(function ($query) use ($asOfDate): void {
                $query->whereNull('effective_from')
                    ->orWhereDate('effective_from', '<=', $asOfDate);
            })
            ->with('ranges')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($policy) {
            return $policy;
        }

        return FormativeInputPolicy::query()
            ->where('year_id', $yearId)
            ->where('is_active', true)
            ->with('ranges')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    public function weeklyPedagogicalHours(int $subjectId, int $gradeId, int $trimesterId, int $yearId, int $teacherId): ?int
    {
        $base = ClassSchedule::query()
            ->where('year_id', $yearId)
            ->where('subject_id', $subjectId)
            ->where('grade_id', $gradeId)
            ->where('teacher_id', $teacherId)
            ->where('is_active', true)
            ->whereNull('deleted_at');

        $schedules = (clone $base)
            ->where('trimester_id', $trimesterId)
            ->with('grade:id,grade_name')
            ->get(['id', 'day', 'start_time', 'end_time', 'grade_id']);

        if ($schedules->isEmpty()) {
            $schedules = (clone $base)
                ->whereNull('trimester_id')
                ->with('grade:id,grade_name')
                ->get(['id', 'day', 'start_time', 'end_time', 'grade_id']);
        }

        if ($schedules->isEmpty()) {
            return null;
        }

        $uniqueSessions = $schedules->unique(
            fn (ClassSchedule $schedule): string => $schedule->day.'|'.$schedule->start_time.'|'.$schedule->end_time
        );

        $totalMinutes = (int) $uniqueSessions->sum(
            fn (ClassSchedule $schedule): int => (int) Carbon::parse($schedule->start_time)->diffInMinutes(Carbon::parse($schedule->end_time))
        );

        if ($totalMinutes <= 0) {
            return null;
        }

        $gradeName = (string) $uniqueSessions->first()->grade->grade_name;
        $minutesPerBlock = str_contains(strtoupper($gradeName), 'BT') ? 40 : 45;

        return max(1, (int) round($totalMinutes / $minutesPerBlock));
    }

    public function minimumRequiredForHours(?int $weeklyHours, ?FormativeInputPolicy $policy): ?int
    {
        if ($weeklyHours === null || $weeklyHours <= 0 || $policy === null) {
            return null;
        }

        $range = $policy->ranges->first(fn (FormativeInputPolicyRange $item): bool => $item->matchesHours($weeklyHours));

        return $range instanceof FormativeInputPolicyRange ? $range->min_formative_inputs : null;
    }

    public function countValidFormativeInputs(int $subjectId, int $gradeId, int $trimesterId, int $yearId, int $teacherId): int
    {
        $activities = Activity::query()
            ->where('status', true)
            ->whereNull('deleted_at')
            ->whereHas('assessmentBlock', function ($query) use ($subjectId, $gradeId, $trimesterId, $yearId, $teacherId): void {
                $query->where('subject_id', $subjectId)
                    ->where('grade_id', $gradeId)
                    ->where('trimester_id', $trimesterId)
                    ->where('year_id', $yearId)
                    ->where('teacher_id', $teacherId)
                    ->where('is_active', true)
                    ->whereNull('deleted_at');
            })
            ->withCount(['activityGrades as valid_grades_count' => function ($query): void {
                $query->whereNull('deleted_at')->whereNotNull('grade');
            }])
            ->get(['id', 'assessment_block_id']);

        return $activities->where('valid_grades_count', '>', 0)->count();
    }

    /**
     * @return array{
     *   subject_id:int,grade_id:int,trimester_id:int,year_id:int,teacher_id:int,weekly_hours:?int,
     *   minimum_required:?int,registered:int,missing:int,compliant:bool,policy_id:?int,policy_name:?string
     * }
     */
    public function evaluate(int $subjectId, int $gradeId, int $trimesterId, int $yearId, int $teacherId): array
    {
        $weeklyHours = $this->weeklyPedagogicalHours($subjectId, $gradeId, $trimesterId, $yearId, $teacherId);
        $policy = $this->resolvePolicyForYear($yearId);
        $minimumRequired = $this->minimumRequiredForHours($weeklyHours, $policy);
        $registered = $this->countValidFormativeInputs($subjectId, $gradeId, $trimesterId, $yearId, $teacherId);
        $missing = $minimumRequired === null ? 0 : max(0, $minimumRequired - $registered);

        return [
            'subject_id' => $subjectId,
            'grade_id' => $gradeId,
            'trimester_id' => $trimesterId,
            'year_id' => $yearId,
            'teacher_id' => $teacherId,
            'weekly_hours' => $weeklyHours,
            'minimum_required' => $minimumRequired,
            'registered' => $registered,
            'missing' => $missing,
            'compliant' => $minimumRequired === null ? true : $registered >= $minimumRequired,
            'policy_id' => $policy?->id,
            'policy_name' => $policy?->name,
        ];
    }

    /**
     * @return array{
     *   subject_id:int,grade_id:int,trimester_id:int,year_id:int,teacher_id:int,weekly_hours:?int,
     *   minimum_required:?int,registered:int,missing:int,compliant:bool,policy_id:?int,policy_name:?string
     * }
     */
    public function ensureCanGenerateSummativeReport(int $subjectId, int $gradeId, int $trimesterId, int $yearId, int $teacherId): array
    {
        $evaluation = $this->evaluate($subjectId, $gradeId, $trimesterId, $yearId, $teacherId);

        if (! $evaluation['compliant']) {
            $minimum = (int) $evaluation['minimum_required'];
            $registered = (int) $evaluation['registered'];
            $missing = (int) $evaluation['missing'];

            throw ValidationException::withMessages([
                'summative_report' => __('Para habilitar la impresión del reporte sumativo debes completar los :min insumos formativos mínimos establecidos para esta asignatura. Actualmente tienes :registered registrados; te faltan :missing.', [
                    'min' => $minimum,
                    'registered' => $registered,
                    'missing' => $missing,
                ]),
            ]);
        }

        return $evaluation;
    }

    /**
     * @param  array<int, array{min_weekly_hours:int|string,max_weekly_hours:int|string|null,min_formative_inputs:int|string}>  $ranges
     */
    public function assertValidRanges(array $ranges): void
    {
        if ($ranges === []) {
            throw ValidationException::withMessages([
                'ranges' => __('Debe registrar al menos un rango de horas pedagógicas.'),
            ]);
        }

        $normalized = collect($ranges)
            ->map(function (array $range): array {
                $min = (int) $range['min_weekly_hours'];
                $maxRaw = $range['max_weekly_hours'];
                $max = ($maxRaw === null || $maxRaw === '') ? null : (int) $maxRaw;
                $required = (int) $range['min_formative_inputs'];

                if ($min <= 0 || $required <= 0) {
                    throw ValidationException::withMessages([
                        'ranges' => __('Los rangos deben tener horas y mínimos mayores a cero.'),
                    ]);
                }

                if ($max !== null && $max < $min) {
                    throw ValidationException::withMessages([
                        'ranges' => __('El máximo de horas no puede ser menor que el mínimo.'),
                    ]);
                }

                return [
                    'min_weekly_hours' => $min,
                    'max_weekly_hours' => $max,
                    'min_formative_inputs' => $required,
                ];
            })
            ->sortBy('min_weekly_hours')
            ->values();

        $previousMax = null;
        foreach ($normalized as $range) {
            if ($previousMax !== null && $range['min_weekly_hours'] <= $previousMax) {
                throw ValidationException::withMessages([
                    'ranges' => __('Los rangos de horas pedagógicas no pueden superponerse.'),
                ]);
            }
            $previousMax = $range['max_weekly_hours'] ?? PHP_INT_MAX;
        }

        if ($normalized->whereNull('max_weekly_hours')->count() > 1) {
            throw ValidationException::withMessages([
                'ranges' => __('Solo puede existir un rango abierto (sin máximo).'),
            ]);
        }

        $openEnded = $normalized->firstWhere('max_weekly_hours', null);
        if ($openEnded !== null && $normalized->last()['min_weekly_hours'] !== $openEnded['min_weekly_hours']) {
            throw ValidationException::withMessages([
                'ranges' => __('El rango abierto debe ser el último rango configurado.'),
            ]);
        }
    }

    public function ensurePolicyForYear(int $yearId, ?int $createdBy = null): FormativeInputPolicy
    {
        $existing = $this->resolvePolicyForYear($yearId);
        if ($existing) {
            return $existing;
        }

        $year = ScolarYear::query()->findOrFail($yearId);
        $policy = FormativeInputPolicy::query()->create([
            'year_id' => $year->id,
            'name' => 'Política insumos formativos '.$year->year_name,
            'is_active' => true,
            'effective_from' => $year->start_date,
            'created_by' => $createdBy,
            'notes' => 'Configuración institucional por defecto.',
        ]);

        foreach (self::DEFAULT_RANGES as $range) {
            $policy->ranges()->create($range);
        }

        return $policy->load('ranges');
    }
}
