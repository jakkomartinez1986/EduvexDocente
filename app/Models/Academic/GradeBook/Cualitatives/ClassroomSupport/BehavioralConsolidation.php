<?php

namespace App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport;

use App\Models\Identity\Users\Student;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $year_id
 * @property int|null $trimester_id
 * @property int $student_id
 * @property int|null $setting_id
 * @property int $setting_version
 * @property string|null $support_letter
 * @property string|null $behavior_description
 * @property bool $is_ambiguous
 * @property string $source_hash
 * @property int $version
 * @property string|null $reason
 * @property bool $closed_under_lock
 * @property int|null $triggered_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'year_id', 'trimester_id', 'student_id', 'setting_id', 'setting_version',
    'support_letter', 'behavior_description', 'is_ambiguous', 'source_hash',
    'version', 'reason', 'closed_under_lock', 'triggered_by',
])]
class BehavioralConsolidation extends Model
{
    protected function casts(): array
    {
        return [
            'year_id' => 'integer',
            'trimester_id' => 'integer',
            'student_id' => 'integer',
            'setting_id' => 'integer',
            'setting_version' => 'integer',
            'is_ambiguous' => 'boolean',
            'version' => 'integer',
            'closed_under_lock' => 'boolean',
            'triggered_by' => 'integer',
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
     * @return BelongsTo<AcademicPeriod, $this>
     */
    public function trimester(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'trimester_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /**
     * @return BelongsTo<BehavioralEvaluationSetting, $this>
     */
    public function setting(): BelongsTo
    {
        return $this->belongsTo(BehavioralEvaluationSetting::class, 'setting_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
