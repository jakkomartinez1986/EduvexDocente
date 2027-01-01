<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Setting\YearSettings\CalendarEvent;
use App\Services\Academic\CalendarEventService;
use Carbon\Carbon;

class CalendarEventObserver
{
    public function saved(CalendarEvent $event): void
    {
        $service = app(CalendarEventService::class);

        $startStr = $event->start_date->toDateString();
        $endStr = $event->end_date->toDateString();

        $originalYearId = (int) ($event->getOriginal('year_id') ?? $event->year_id);
        $originalStartRaw = $event->getOriginal('start_date');
        $originalEndRaw = $event->getOriginal('end_date');

        $originalStart = $originalStartRaw !== null ? Carbon::parse($originalStartRaw)->toDateString() : $startStr;
        $originalEnd = $originalEndRaw !== null ? Carbon::parse($originalEndRaw)->toDateString() : $endStr;

        if ($originalYearId !== (int) $event->year_id) {
            $service->syncNonWorkingRange($originalYearId, $originalStart, $originalEnd);
        }

        $from = min($startStr, $originalStart);
        $to = max($endStr, $originalEnd);

        $service->syncNonWorkingRange((int) $event->year_id, $from, $to);
    }

    public function deleted(CalendarEvent $event): void
    {
        app(CalendarEventService::class)->syncNonWorkingRange(
            (int) $event->year_id,
            $event->start_date->toDateString(),
            $event->end_date->toDateString(),
        );
    }

    public function restored(CalendarEvent $event): void
    {
        app(CalendarEventService::class)->syncNonWorkingRange(
            (int) $event->year_id,
            $event->start_date->toDateString(),
            $event->end_date->toDateString(),
        );
    }
}
