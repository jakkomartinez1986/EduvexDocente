<?php

namespace App\Models\Setting\EducationalSettings;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $formative_input_policy_id
 * @property int $min_weekly_hours
 * @property int|null $max_weekly_hours
 * @property int $min_formative_inputs
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['formative_input_policy_id', 'min_weekly_hours', 'max_weekly_hours', 'min_formative_inputs'])]
class FormativeInputPolicyRange extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'formative_input_policy_id' => 'integer',
            'min_weekly_hours' => 'integer',
            'max_weekly_hours' => 'integer',
            'min_formative_inputs' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FormativeInputPolicy, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(FormativeInputPolicy::class, 'formative_input_policy_id');
    }

    public function matchesHours(int $weeklyHours): bool
    {
        if ($weeklyHours < $this->min_weekly_hours) {
            return false;
        }

        if ($this->max_weekly_hours === null) {
            return true;
        }

        return $weeklyHours <= $this->max_weekly_hours;
    }
}
