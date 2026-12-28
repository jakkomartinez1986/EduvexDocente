<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralConsolidation;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralEvaluationSetting;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\GradeClosure;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupport;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupportIndicator;
use App\Models\User;
use App\Services\Identity\SuperAdminService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

final class BehavioralEvaluationService
{
    public const SOCIAL_EJE = 'Habilidades Sociales';

    public const EMOTIONAL_EJE = 'Habilidades Emocionales';

    public const MIN_SCORE = 4;

    public const MAX_SCORE = 16;

    private const LETTER_BY_VALUE = [4 => 'S', 3 => 'F', 2 => 'O', 1 => 'N'];

    public const DESCRIPTIONS = [
        'Transforma los desacuerdos en oportunidades de crecimiento y cooperación.',
        'Se involucra y participa en iniciativas que favorecen la convivencia pacífica.',
        'Demuestra habilidades para llegar a acuerdos y asumir compromisos.',
        'Muestra limitaciones para llegar a acuerdos y asumir compromisos.',
        'Requiere acompañamiento comportamental.',
    ];

    public const DEFAULT_THRESHOLDS = [
        ['min' => 15, 'max' => 16, 'description' => self::DESCRIPTIONS[0]],
        ['min' => 12, 'max' => 14, 'description' => self::DESCRIPTIONS[1]],
        ['min' => 9, 'max' => 11, 'description' => self::DESCRIPTIONS[2]],
        ['min' => 6, 'max' => 8, 'description' => self::DESCRIPTIONS[3]],
        ['min' => 4, 'max' => 5, 'description' => self::DESCRIPTIONS[4]],
    ];

    public function __construct(
        private readonly QualitativeGradeService $qualitative,
        private readonly PdfReportCache $pdfCache,
    ) {}

    public function bucket(int $yearId): string
    {
        return 'behavioral:'.$yearId;
    }

    public function activeSetting(int $yearId): ?BehavioralEvaluationSetting
    {
        return BehavioralEvaluationSetting::query()
            ->where('year_id', $yearId)
            ->where('is_active', true)
            ->latest('version')
            ->first();
    }

    /**
     * @param  array<int, int|string>  $selectedSocialSkillIds
     * @param  array<int, array<string, mixed>>  $thresholds
     */
    public function saveSetting(
        int $yearId,
        array $selectedSocialSkillIds,
        array $thresholds,
        ?int $actorId = null,
        ?string $notes = null,
    ): BehavioralEvaluationSetting {
        $current = $this->activeSetting($yearId);

        if ($current?->status === BehavioralEvaluationSetting::STATUS_FROZEN) {
            throw new \RuntimeException('La configuración comportamental del año lectivo está congelada.');
        }

        $emotional = IntegralClassroomSupportIndicator::query()
            ->where('eje', self::EMOTIONAL_EJE)
            ->firstOrFail();

        $skillIds = $this->validateSocialSelection($selectedSocialSkillIds);
        $validatedThresholds = $this->validateThresholds($thresholds);

        if ($current !== null) {
            BehavioralEvaluationSetting::query()
                ->where('year_id', $yearId)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        $nextVersion = ((int) BehavioralEvaluationSetting::query()
            ->where('year_id', $yearId)
            ->max('version')) + 1;

        $setting = BehavioralEvaluationSetting::create([
            'year_id' => $yearId,
            'version' => $nextVersion,
            'status' => BehavioralEvaluationSetting::STATUS_PUBLISHED,
            'is_active' => true,
            'emotional_skill_id' => (int) $emotional->id,
            'selected_social_skill_ids' => $skillIds,
            'thresholds' => $validatedThresholds,
            'created_by' => $actorId,
            'notes' => $notes,
        ]);

        $this->pdfCache->invalidate($this->bucket($yearId));

        return $setting;
    }

    public function freezeSetting(int $yearId): BehavioralEvaluationSetting
    {
        $setting = $this->activeSetting($yearId);

        if ($setting === null) {
            throw new \RuntimeException('No existe configuración comportamental activa para el año lectivo.');
        }

        $setting->update([
            'status' => BehavioralEvaluationSetting::STATUS_FROZEN,
            'frozen_at' => Carbon::now(),
        ]);

        $this->pdfCache->invalidate($this->bucket($yearId));

        return $setting->refresh();
    }

    /**
     * @param  array<int, int|string>  $skillIds
     * @return list<int>
     */
    public function validateSocialSelection(array $skillIds): array
    {
        $normalized = array_values(array_unique(array_map('intval', $skillIds)));

        if (count($normalized) !== 3) {
            throw new \InvalidArgumentException('La evaluación comportamental requiere exactamente tres habilidades sociales.');
        }

        $validIds = IntegralClassroomSupportIndicator::query()
            ->where('eje', self::SOCIAL_EJE)
            ->whereIn('id', $normalized)
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();

        if (count($validIds) !== 3) {
            throw new \InvalidArgumentException('Las habilidades seleccionadas deben pertenecer al eje Habilidades Sociales.');
        }

        sort($normalized);

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>  $thresholds
     * @return list<array{min: int, max: int, description: string}>
     */
    public function validateThresholds(array $thresholds): array
    {
        $normalized = [];
        $descriptions = [];
        $coverage = array_fill(self::MIN_SCORE, self::MAX_SCORE - self::MIN_SCORE + 1, 0);

        if (count($thresholds) !== count(self::DESCRIPTIONS)) {
            throw new \InvalidArgumentException('La matriz debe contener exactamente cinco descripciones oficiales.');
        }

        foreach ($thresholds as $range) {
            if (! isset($range['min'], $range['max'], $range['description'])) {
                throw new \InvalidArgumentException('Cada umbral requiere min, max y description.');
            }

            $min = is_numeric($range['min']) ? (int) $range['min'] : -1;
            $max = is_numeric($range['max']) ? (int) $range['max'] : -1;
            $description = trim(is_string($range['description']) ? $range['description'] : '');

            if ($min > $max || $min < self::MIN_SCORE || $max > self::MAX_SCORE) {
                throw new \InvalidArgumentException('Los rangos de la matriz deben estar dentro de 4 a 16 y ser ordenados.');
            }

            if (! in_array($description, self::DESCRIPTIONS, true) || in_array($description, $descriptions, true)) {
                throw new \InvalidArgumentException('Cada descripción oficial debe aparecer una sola vez en la matriz.');
            }

            $descriptions[] = $description;

            for ($score = $min; $score <= $max; $score++) {
                $coverage[$score]++;
            }

            $normalized[] = ['min' => $min, 'max' => $max, 'description' => $description];
        }

        foreach ($coverage as $count) {
            if ($count !== 1) {
                throw new \InvalidArgumentException('La matriz de umbrales debe cubrir todos los puntajes de 4 a 16 sin vacíos ni solapamientos.');
            }
        }

        usort($normalized, fn (array $a, array $b): int => $b['min'] <=> $a['min']);

        return $normalized;
    }

    /**
     * @param  array<int, array{min: int, max: int, description: string}>  $thresholds
     */
    public function descriptionForScore(int $score, array $thresholds): ?string
    {
        $matches = array_values(array_filter(
            $thresholds,
            fn (array $range): bool => $score >= $range['min'] && $score <= $range['max'],
        ));

        return count($matches) === 1 ? (string) $matches[0]['description'] : null;
    }

    public function closeGrades(int $yearId, ?int $trimesterId, int $actorId, ?string $notes = null): GradeClosure
    {
        $closure = GradeClosure::query()->updateOrCreate(
            ['year_id' => $yearId, 'trimester_id' => $trimesterId],
            [
                'closed_at' => Carbon::now(),
                'closed_by' => $actorId,
                'is_locked' => true,
                'notes' => $notes,
            ],
        );

        if ($this->activeSetting($yearId) !== null) {
            $this->freezeSetting($yearId);
        }

        return $closure;
    }

    public function closureFor(int $yearId, ?int $trimesterId): ?GradeClosure
    {
        return GradeClosure::query()
            ->where('year_id', $yearId)
            ->where('trimester_id', $trimesterId)
            ->where('is_locked', true)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function computeForStudent(int $studentId, int $yearId, ?int $trimesterId = null): array
    {
        $setting = $this->activeSetting($yearId);
        $closed = $this->closureFor($yearId, $trimesterId) !== null;

        if ($setting === null) {
            return [
                'setting' => null,
                'support_letter' => null,
                'behavior_description' => null,
                'is_ambiguous' => true,
                'source_hash' => hash('sha256', 'no-setting:'.$yearId),
                'closed_under_lock' => $closed,
                'requires_authorized_recalculation' => false,
            ];
        }

        $indicators = IntegralClassroomSupportIndicator::query()->orderBy('order')->get();
        $allIds = $indicators->pluck('id')->map(fn (int|string $id): int => (int) $id)->all();
        $behaviorIds = array_merge([(int) $setting->emotional_skill_id], $setting->selected_social_skill_ids);
        $supportIds = array_values(array_diff($allIds, $behaviorIds));

        $records = IntegralClassroomSupport::query()
            ->where('student_id', $studentId)
            ->where('year_id', $yearId)
            ->when(
                $trimesterId !== null,
                fn ($q) => $q->where('trimester_id', $trimesterId),
                fn ($q) => $q->whereHas('trimester', fn ($t) => $t->where('is_supletorio', false)),
            )
            ->get()
            ->groupBy('skill_id');

        $valueFor = function (int $skillId) use ($records, $trimesterId): ?int {
            $values = $records->get($skillId)
                ?->map(fn (IntegralClassroomSupport $record): ?int => $this->qualitative->qualitativeValueFor($record->value))
                ->filter(fn (?int $value): bool => $value !== null)
                ->values()
                ->all() ?? [];

            if ($values === []) {
                return null;
            }

            if ($trimesterId !== null || count($values) === 1) {
                return (int) $values[0];
            }

            return (int) round(array_sum($values) / count($values));
        };

        $behaviorValues = array_map($valueFor, $behaviorIds);
        $supportValues = array_map($valueFor, $supportIds);

        $hasBehaviorData = count(array_filter($behaviorValues, fn (?int $v): bool => $v !== null)) > 0;
        $hasSupportData = count(array_filter($supportValues, fn (?int $v): bool => $v !== null)) > 0;

        $supportLetters = array_map(
            fn (?int $value): ?string => $value !== null ? (self::LETTER_BY_VALUE[$value] ?? null) : null,
            $supportValues,
        );

        $supportLetter = $hasSupportData
            ? ($this->qualitative->calculateAverageFromValues('classroom_support', $supportLetters) ?? '-')
            : null;

        $completeBehavior = count(array_filter($behaviorValues, fn (?int $v): bool => $v !== null)) === count($behaviorIds);
        $description = $completeBehavior
            ? $this->descriptionForScore(array_sum($behaviorValues), $setting->thresholds)
            : null;

        $sourceHash = hash('sha256', json_encode([
            'setting_id' => $setting->id,
            'setting_version' => $setting->version,
            'emotional_skill_id' => $setting->emotional_skill_id,
            'selected_social_skill_ids' => $setting->selected_social_skill_ids,
            'thresholds' => $setting->thresholds,
            'behavior_values' => $behaviorValues,
            'support_values' => $supportValues,
        ], JSON_THROW_ON_ERROR));

        return [
            'setting' => $setting,
            'support_letter' => $supportLetter,
            'behavior_description' => $description,
            'is_ambiguous' => ! $completeBehavior || $description === null,
            'source_hash' => $sourceHash,
            'closed_under_lock' => $closed,
            'requires_authorized_recalculation' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function consolidateForStudent(int $studentId, int $yearId, ?int $trimesterId = null): array
    {
        $computed = $this->computeForStudent($studentId, $yearId, $trimesterId);
        $latest = $this->latestConsolidation($studentId, $yearId, $trimesterId);

        if ($latest !== null && $latest->source_hash === $computed['source_hash']) {
            return array_merge($computed, [
                'consolidation' => $latest,
                'requires_authorized_recalculation' => false,
            ]);
        }

        if ($latest !== null && $computed['closed_under_lock']) {
            return array_merge($computed, [
                'consolidation' => $latest,
                'requires_authorized_recalculation' => true,
            ]);
        }

        $latestVersion = $latest->version ?? 0;
        $setting = $computed['setting'];

        $consolidation = BehavioralConsolidation::create([
            'year_id' => $yearId,
            'trimester_id' => $trimesterId,
            'student_id' => $studentId,
            'setting_id' => $setting?->id,
            'setting_version' => $setting->version ?? 0,
            'support_letter' => $computed['support_letter'],
            'behavior_description' => $computed['behavior_description'],
            'is_ambiguous' => $computed['is_ambiguous'],
            'source_hash' => $computed['source_hash'],
            'version' => $latestVersion + 1,
            'reason' => $latest === null ? 'initial' : 'source_changed',
            'closed_under_lock' => $computed['closed_under_lock'],
        ]);

        return array_merge($computed, [
            'consolidation' => $consolidation,
            'requires_authorized_recalculation' => false,
        ]);
    }

    public function recalculateAuthorized(
        int $yearId,
        int $studentId,
        ?int $trimesterId,
        User $actor,
        string $reason = 'authorized_recalculation',
    ): BehavioralConsolidation {
        if (! $actor->hasAnyRole(['ADMIN', SuperAdminService::ROLE_NAME])) {
            throw new AuthorizationException('Solo ADMIN o SUPER-ADMIN pueden recalcular consolidaciones tras cierre de Junta.');
        }

        $computed = $this->computeForStudent($studentId, $yearId, $trimesterId);
        $latest = $this->latestConsolidation($studentId, $yearId, $trimesterId);

        $latestVersion = $latest->version ?? 0;
        $setting = $computed['setting'];

        $consolidation = BehavioralConsolidation::create([
            'year_id' => $yearId,
            'trimester_id' => $trimesterId,
            'student_id' => $studentId,
            'setting_id' => $setting?->id,
            'setting_version' => $setting->version ?? 0,
            'support_letter' => $computed['support_letter'],
            'behavior_description' => $computed['behavior_description'],
            'is_ambiguous' => $computed['is_ambiguous'],
            'source_hash' => $computed['source_hash'],
            'version' => $latestVersion + 1,
            'reason' => $reason !== '' ? $reason : 'authorized_recalculation',
            'closed_under_lock' => true,
            'triggered_by' => (int) $actor->id,
        ]);

        $this->pdfCache->invalidate($this->bucket($yearId));

        return $consolidation;
    }

    public function pendingDivergenceCount(int $yearId): int
    {
        $count = 0;

        foreach ($this->lockedTrimesterIds($yearId) as $trimesterId) {
            foreach ($this->studentIdsForYear($yearId) as $studentId) {
                $computed = $this->computeForStudent($studentId, $yearId, $trimesterId);
                $latest = $this->latestConsolidation($studentId, $yearId, $trimesterId);

                if ($latest !== null && $latest->source_hash !== $computed['source_hash']) {
                    $count++;
                }
            }
        }

        return $count;
    }

    public function recalculateDivergences(int $yearId, User $actor, string $reason = 'Correccion tras cierre de Junta'): int
    {
        $count = 0;

        foreach ($this->lockedTrimesterIds($yearId) as $trimesterId) {
            foreach ($this->studentIdsForYear($yearId) as $studentId) {
                $computed = $this->computeForStudent($studentId, $yearId, $trimesterId);
                $latest = $this->latestConsolidation($studentId, $yearId, $trimesterId);

                if ($latest !== null && $latest->source_hash === $computed['source_hash']) {
                    continue;
                }

                $this->recalculateAuthorized($yearId, $studentId, $trimesterId, $actor, $reason);
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return list<int|null>
     */
    private function lockedTrimesterIds(int $yearId): array
    {
        /** @var list<int|null> */
        return GradeClosure::query()
            ->where('year_id', $yearId)
            ->where('is_locked', true)
            ->distinct()
            ->pluck('trimester_id')
            ->map(fn (int|string|null $id): ?int => $id === null ? null : (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function studentIdsForYear(int $yearId): array
    {
        /** @var list<int> */
        return IntegralClassroomSupport::query()
            ->where('year_id', $yearId)
            ->distinct()
            ->pluck('student_id')
            ->merge(BehavioralConsolidation::query()->where('year_id', $yearId)->distinct()->pluck('student_id'))
            ->unique()
            ->map(fn (int|string $id): int => (int) $id)
            ->values()
            ->all();
    }

    private function latestConsolidation(int $studentId, int $yearId, ?int $trimesterId): ?BehavioralConsolidation
    {
        return BehavioralConsolidation::query()
            ->where('student_id', $studentId)
            ->where('year_id', $yearId)
            ->where('trimester_id', $trimesterId)
            ->orderByDesc('version')
            ->first();
    }
}
