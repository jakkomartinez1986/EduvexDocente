<?php

namespace App\Models\Setting\Messaging;

use App\Models\Identity\Users\Teacher;
use Database\Factories\Setting\Messaging\TeacherAutoNotificationPreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $teacher_id
 * @property bool $is_active
 * @property string $frequency
 * @property array<int, string>|null $channels
 * @property Carbon|null $last_sent_at
 * @property string|null $last_low_performance_digest
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'teacher_id', 'is_active', 'frequency', 'channels',
    'last_sent_at', 'last_low_performance_digest',
])]
class TeacherAutoNotificationPreference extends Model
{
    /** @use HasFactory<TeacherAutoNotificationPreferenceFactory> */
    use HasFactory;

    public const FREQUENCY_DAILY = 'daily';

    public const FREQUENCY_WEEKLY = 'weekly';

    public const DEFAULT_FREQUENCY = self::FREQUENCY_WEEKLY;

    protected function casts(): array
    {
        return [
            'teacher_id' => 'integer',
            'is_active' => 'boolean',
            'channels' => 'array',
            'last_sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
