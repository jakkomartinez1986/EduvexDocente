<?php

namespace App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport;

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
 * @property Carbon $closed_at
 * @property int $closed_by
 * @property bool $is_locked
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['year_id', 'trimester_id', 'closed_at', 'closed_by', 'is_locked', 'notes'])]
class GradeClosure extends Model
{
    protected function casts(): array
    {
        return [
            'year_id' => 'integer',
            'trimester_id' => 'integer',
            'closed_at' => 'datetime',
            'closed_by' => 'integer',
            'is_locked' => 'boolean',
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
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
