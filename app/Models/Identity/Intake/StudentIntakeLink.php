<?php

namespace App\Models\Identity\Intake;

use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use Database\Factories\Identity\Intake\StudentIntakeLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $grade_id
 * @property int $year_id
 * @property string $type
 * @property string $token_hash
 * @property Carbon|null $expires_at
 * @property int|null $max_uses
 * @property int $uses_count
 * @property bool $is_revoked
 * @property int|null $created_by
 * @property Carbon|null $last_used_at
 *
 * @use HasFactory<StudentIntakeLinkFactory>
 */
#[Fillable([
    'grade_id', 'year_id', 'type', 'token_hash', 'token_encrypted', 'expires_at',
    'max_uses', 'uses_count', 'is_revoked', 'created_by', 'last_used_at',
])]
class StudentIntakeLink extends Model
{
    /** @use HasFactory<StudentIntakeLinkFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'grade_id' => 'integer',
            'year_id' => 'integer',
            'token_encrypted' => 'encrypted',
            'expires_at' => 'datetime',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'is_revoked' => 'boolean',
            'created_by' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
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
     * @return HasMany<StudentIntakeSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(StudentIntakeSubmission::class);
    }

    public function isUsable(): bool
    {
        if ($this->is_revoked) {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        if ($this->max_uses !== null && $this->uses_count >= $this->max_uses) {
            return false;
        }

        return true;
    }

    public function canBeReactivated(): bool
    {
        return $this->is_revoked
            && (! $this->expires_at || $this->expires_at->isFuture())
            && ($this->max_uses === null || $this->uses_count < $this->max_uses);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function usable(Builder $query): void
    {
        $query->where('is_revoked', false)
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->where(function (Builder $query): void {
                $query->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses');
            });
    }
}
