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
        $notification = $this->academicNotification;
        $student = $notification->student?->user?->fullname ?? '-';
        $teacher = $notification->teacher?->user?->fullname ?? '-';
        $appointmentDate = $notification->appointment_date?->format('d/m/Y');
        $appointmentTime = $notification->appointment_time?->format('H:i');

        $mail = (new MailMessage)
            ->subject('Notificaci?n Acad?mica - '.$notification->code)
            ->greeting('Estimado(a) representante,')
            ->line('Estudiante: '.$student)
            ->line('Docente: '.$teacher);

        if ($appointmentDate) {
            $mail->line('Fecha de citaci?n: '.$appointmentDate.($appointmentTime ? ' '.$appointmentTime : ''));
        }

        $mail->line('Mensaje:')
            ->line((string) $notification->message)
            ->line('C?digo: '.$notification->code);

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
