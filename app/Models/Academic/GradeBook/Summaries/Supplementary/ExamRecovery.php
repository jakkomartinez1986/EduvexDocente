<?php

namespace App\Models\Academic\GradeBook\Summaries\Supplementary;

use App\Models\Identity\Users\Student;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property string|null $client_uid
 * @property int $subject_id
 * @property int $grade_id
 * @property int $trimester_id
 * @property int|null $year_id
 * @property int|null $recorded_by
 * @property int $attempt_number
 * @property float $original_grade
 * @property float $recovery_grade
 * @property string $update_method
 * @property float|null $final_grade
 * @property bool $is_applied
 * @property Carbon|null $applied_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'student_id', 'client_uid', 'subject_id', 'grade_id', 'trimester_id', 'year_id', 'recorded_by',
    'attempt_number', 'original_grade', 'recovery_grade',
    'update_method', 'final_grade', 'is_applied', 'applied_at',
])]
class ExamRecovery extends Model
{
    use HasFactory, SoftDeletes;

    public const METHOD_AVERAGE = 'average';

    public const METHOD_HIGHEST = 'highest';

    public const METHODS = [
        self::METHOD_AVERAGE => 'Promedio',
        self::METHOD_HIGHEST => 'La mas alta',
    ];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'subject_id' => 'integer',
            'grade_id' => 'integer',
            'trimester_id' => 'integer',
            'year_id' => 'integer',
            'recorded_by' => 'integer',
            'attempt_number' => 'integer',
            'original_grade' => 'float',
            'recovery_grade' => 'float',
            'final_grade' => 'float',
            'is_applied' => 'boolean',
            'applied_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function trimester(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'trimester_id');
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(ScolarYear::class, 'year_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->update_method] ?? $this->update_method;
    }

    /**
     * Nota final del refuerzo de examen (regla A/B/C con truncado a 2 decimales).
     *
     * - A: original < 7  -> MIN(TRUNCAR((original + refuerzo) / 2), 7)
     * - B: 7 <= original < 9 -> MIN(TRUNCAR((original + refuerzo) / 2), 9)
     * - C: original >= 9 -> se conserva la nota original (no se aplica refuerzo)
     *
     * El parametro $method se conserva por compatibilidad con registros y
     * clientes offline; la regla del examen no depende de el.
     */
    public static function computeFinalGrade(float $originalGrade, float $recoveryGrade, string $method): float
    {
        if ($originalGrade >= 9.0) {
            return self::truncate($originalGrade);
        }

        $average = self::truncate(($originalGrade + $recoveryGrade) / 2);
        $cap = $originalGrade < 7.0 ? 7.0 : 9.0;

        return min($average, $cap);
    }

    private static function truncate(float $value): float
    {
        return floor($value * 100) / 100;
    }
}
