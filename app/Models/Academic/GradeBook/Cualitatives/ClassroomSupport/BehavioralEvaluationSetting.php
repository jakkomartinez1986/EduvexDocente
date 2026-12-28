<?php

namespace App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport;

use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $year_id
 * @property int $version
 * @property string $status
 * @property bool $is_active
 * @property int $emotional_skill_id
 * @property array<int, int> $selected_social_skill_ids
 * @property array<int, array{min:int,max:int,description:string}> $thresholds
 * @property int|null $created_by
 * @property Carbon|null $frozen_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'year_id', 'version', 'status', 'is_active', 'emotional_skill_id',
    'selected_social_skill_ids', 'thresholds', 'created_by', 'frozen_at', 'notes',
])]
class BehavioralEvaluationSetting extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FROZEN = 'frozen';

    protected function casts(): array
    {
        return [
            'year_id' => 'integer',
            'version' => 'integer',
            'is_active' => 'boolean',
            'emotional_skill_id' => 'integer',
            'selected_social_skill_ids' => 'array',
            'thresholds' => 'array',
            'created_by' => 'integer',
            'frozen_at' => 'datetime',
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
     * @return BelongsTo<IntegralClassroomSupportIndicator, $this>
     */
    public function emotionalSkill(): BelongsTo
    {
        return $this->belongsTo(IntegralClassroomSupportIndicator::class, 'emotional_skill_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
