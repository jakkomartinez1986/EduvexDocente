<?php

declare(strict_types=1);

namespace App\Models\Setting\YearSettings;

use App\Enums\CalendarEventCategory;
use Carbon\CarbonInterface;
use Database\Factories\Setting\YearSettings\CalendarEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $year_id
 * @property int|null $trimester_id
 * @property string $title
 * @property CalendarEventCategory $category
 * @property CarbonInterface $start_date
 * @property CarbonInterface $end_date
 * @property string|null $description
 * @property string|null $location
 * @property bool $is_non_working
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'year_id', 'trimester_id', 'title', 'category', 'start_date', 'end_date',
    'description', 'location', 'is_non_working',
])]
class CalendarEvent extends Model
{
    /** @use HasFactory<CalendarEventFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (CalendarEvent $event): void {
            if (blank($event->end_date) && filled($event->start_date)) {
                $event->end_date = $event->start_date;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'year_id' => 'integer',
            'trimester_id' => 'integer',
            'category' => CalendarEventCategory::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'is_non_working' => 'boolean',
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
     * Eventos que intersectan el rango [$from, $to] (inclusive).
     *
     * @param  Builder<CalendarEvent>  $query
     * @return Builder<CalendarEvent>
     */
    public function scopeOverlapping(Builder $query, string $from, string $to): Builder
    {
        return $query
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from);
    }
}
