<?php

namespace App\Services\Academic;

use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\YearSettings\GradingScheme;

final class Gradebook2026PolicyService
{
    public function truncate(float $value, int $decimals = 2): float
    {
        $factor = 10 ** $decimals;

        return floor($value * $factor + 1e-10) / $factor;
    }

    public function structureForGrade(?int $gradeId): string
    {
        if (! $gradeId) {
            return 'unknown';
        }

        $grade = Grade::with('nivel')->find($gradeId);
        $name = mb_strtolower((string) ($grade?->nivel->nivel_name ?? ''));
        $name = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $name);

        if (str_contains($name, 'educacion inicial')) {
            return 'inicial';
        }
        if (str_contains($name, 'preparatoria')) {
            return 'preparatoria';
        }
        if (str_contains($name, 'elemental')) {
            return 'elemental';
        }
        if (str_contains($name, 'media') || str_contains($name, 'superior') || str_contains($name, 'bachillerato')) {
            return 'media_superior_bachillerato';
        }

        return 'unknown';
    }

    public function allowsSummative(?int $gradeId): bool
    {
        return in_array($this->structureForGrade($gradeId), ['elemental', 'media_superior_bachillerato'], true);
    }

    /**
     * @return list<int>
     */
    public function formativePartialsForGrade(?int $gradeId): array
    {
        return match ($this->structureForGrade($gradeId)) {
            'inicial', 'preparatoria', 'elemental' => [1, 2, 3],
            'media_superior_bachillerato' => [1, 2],
            default => [],
        };
    }

    public function allowsFormativePartial(?int $gradeId, int $partial): bool
    {
        return in_array($partial, $this->formativePartialsForGrade($gradeId), true);
    }

    public function quantitativeEquivalent(float $grade): string
    {
        $grade = $this->truncate($grade);

        if ($grade >= 10) {
            return 'A+';
        }
        if ($grade >= 9) {
            return 'A-';
        }
        if ($grade >= 8) {
            return 'B+';
        }
        if ($grade >= 7) {
            return 'B-';
        }
        if ($grade >= 6) {
            return 'C+';
        }
        if ($grade >= 5) {
            return 'C-';
        }
        if ($grade >= 4.01) {
            return 'D+';
        }
        if ($grade >= 3.99) {
            return 'D-';
        }
        if ($grade >= 2) {
            return 'E+';
        }
        if ($grade >= 1) {
            return 'E-';
        }

        return 'E-';
    }

    public function annualAverage(float $trimester1, float $trimester2, float $trimester3): float
    {
        return $this->truncate(($trimester1 + $trimester2 + $trimester3) / 3);
    }

    public function isSupplementaryEligible(?float $annualAverage): bool
    {
        return $annualAverage !== null && $annualAverage >= 4.01 && $annualAverage <= 6.99;
    }

    public function annualFinalGrade(?float $annualAverage, ?float $supplementaryGrade): ?float
    {
        if ($annualAverage === null) {
            return null;
        }

        if ($this->isSupplementaryEligible($annualAverage) && $supplementaryGrade !== null && $supplementaryGrade >= 7) {
            return 7.0;
        }

        return $annualAverage;
    }

    public function trimesterAverage(
        ?float $formativeAverage,
        ?float $examGrade,
        ?float $projectGrade,
        ?GradingScheme $scheme,
    ): ?float {
        if (! $scheme || ($formativeAverage === null && $examGrade === null && $projectGrade === null)) {
            return null;
        }

        $formativeWeighted = $formativeAverage !== null
            ? $this->truncate($formativeAverage * $scheme->formative_percentage / 100)
            : 0.0;
        $examWeighted = $examGrade !== null
            ? $this->truncate($examGrade * $scheme->exam_percentage / 100)
            : 0.0;
        $projectWeighted = $projectGrade !== null
            ? $this->truncate($projectGrade * $scheme->project_percentage / 100)
            : 0.0;

        return $this->truncate($formativeWeighted + $examWeighted + $projectWeighted);
    }
}
