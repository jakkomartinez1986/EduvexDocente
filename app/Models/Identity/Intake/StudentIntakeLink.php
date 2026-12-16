<?php

namespace App\Models\Identity\Intake;

use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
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
 */
#[Fillable([
    'grade_id', 'year_id', 'type', 'token_hash', 'expires_at',
    'max_uses', 'uses_count', 'is_revoked', 'created_by', 'last_used_at',
])]
class StudentIntakeLink extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'grade_id' => 'integer',
            'year_id' => 'integer',
            'expires_at' => 'datetime',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'is_revoked' => 'boolean',
            'created_by' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(ScolarYear::class, 'year_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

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
