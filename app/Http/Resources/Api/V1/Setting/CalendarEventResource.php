<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Setting;

use App\Enums\CalendarEventCategory;
use App\Models\Setting\YearSettings\CalendarEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @mixin CalendarEvent
 */
final class CalendarEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CalendarEvent $event */
        $event = $this->resource;

        $category = $event->category instanceof CalendarEventCategory
            ? $event->category
            : CalendarEventCategory::tryFrom((string) $event->category);

        return [
            'id' => $event->id,
            'year_id' => $event->year_id,
            'trimester_id' => $event->trimester_id !== null ? (int) $event->trimester_id : null,
            'title' => $event->title,
            'category' => $category?->value ?? (string) $event->category,
            'category_label' => $category?->label(),
            'start_date' => Carbon::parse($event->start_date)->toDateString(),
            'end_date' => Carbon::parse($event->end_date)->toDateString(),
            'description' => $event->description,
            'location' => $event->location,
            'is_non_working' => (bool) $event->is_non_working,
        ];
    }
}
