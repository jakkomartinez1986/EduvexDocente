<?php

namespace App\Services\Messaging;

use App\Models\Identity\Users\Representative;
use App\Models\StudentManagement\Academics\AcademicNotification;

/**
 * Single source of truth for notification message texts shared by
 * API sending and manual (wa.me) sending, so every channel carries
 * exactly the same text.
 */
class NotificationMessageBuilder
{
    /**
     * The exact WhatsApp message text previously generated inline by the
     * incidents components.
     */
    public function whatsappMessage(AcademicNotification $notification, ?Representative $representative): string
    {
        $representativeName = $representative !== null ? data_get($representative, 'user.full_name') : null;
        $greeting = ($representativeName ? 'Estimado(a) '.$representativeName : 'Estimado(a) representante').':';

        $message = trim((string) $notification->message);
        if ($message === '') {
            $message = 'Le compartimos la notificación '.$notification->code.' correspondiente al estudiante '.(data_get($notification, 'student.user.fullname') ?? '-').'.';
        }

        return $greeting."\n\n".$message."\n\nC?digo: ".$notification->code;
    }
}
