<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Messaging\AutomaticNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendAutomaticTeacherNotifications implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct()
    {
        $this->onQueue('notifications');
    }

    public function uniqueId(): string
    {
        return 'auto-teacher-notifications:'.now()->toDateString();
    }

    public function handle(AutomaticNotificationService $service): void
    {
        $service->sendDueNotifications();
    }
}
