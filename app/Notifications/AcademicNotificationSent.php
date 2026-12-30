<?php

namespace App\Notifications;

use App\Models\StudentManagement\Academics\AcademicNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AcademicNotificationSent extends Notification
{
    use Queueable;

    public function __construct(
        public AcademicNotification $academicNotification,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'id' => $this->academicNotification->id,
            'code' => $this->academicNotification->code,
            'type' => $this->academicNotification->type,
            'message' => $this->academicNotification->message,
            'teacher_name' => $this->academicNotification->teacher?->user?->fullname ?? '',
            'student_name' => $this->academicNotification->student?->user?->fullname ?? '',
            'appointment_date' => $this->academicNotification->appointment_date?->format('d/m/Y'),
            'appointment_time' => $this->academicNotification->appointment_time?->format('H:i'),
            'generated_date' => $this->academicNotification->generated_date?->format('d/m/Y'),
            'url' => '/system/teacher/notifications',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toDatabase($notifiable);

        $mail = (new MailMessage)
            ->subject('Notificación Académica - '.$data['code'])
            ->greeting('Estimado(a) representante,')
            ->line('Estudiante: '.$data['student_name'])
            ->line('Docente: '.$data['teacher_name']);

        if ($data['appointment_date']) {
            $mail->line('Fecha de citación: '.$data['appointment_date'].($data['appointment_time'] ? ' '.$data['appointment_time'] : ''));
        }

        $mail->line('Mensaje:')
            ->line((string) $data['message'])
            ->line('Código: '.$data['code']);

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
