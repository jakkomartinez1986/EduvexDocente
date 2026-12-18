<?php

namespace App\Models\Setting\EducationalSettings;

use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $year_id
 * @property string $name
 * @property bool $is_active
 * @property Carbon|null $effective_from
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['year_id', 'name', 'is_active', 'effective_from', 'notes', 'created_by'])]
class FormativeInputPolicy extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'year_id' => 'integer',
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'created_by' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<FormativeInputPolicyRange, $this>
     */
    public function ranges(): HasMany
    {
        return $this->hasMany(FormativeInputPolicyRange::class)->orderBy('min_weekly_hours');
    }

    public function isActive(): bool
    {
        return $this->is_active === true;
    }
}
