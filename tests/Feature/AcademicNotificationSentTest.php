<?php

use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\StudentManagement\Academics\AcademicNotification;
use App\Models\User;
use App\Notifications\AcademicNotificationSent;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

test('envia la notificacion por el canal database y persiste en la tabla notifications', function () {
    expect(Schema::hasTable('notifications'))->toBeTrue();

    $recipient = User::factory()->create();

    $teacherUser = new User;
    $teacherUser->lastname = 'PEREZ';
    $teacherUser->name = 'JUAN';
    $teacher = new Teacher;
    $teacher->setRelation('user', $teacherUser);

    $studentUser = new User;
    $studentUser->lastname = 'LOPEZ';
    $studentUser->name = 'LUIS';
    $student = new Student;
    $student->setRelation('user', $studentUser);

    $notification = new AcademicNotification;
    $notification->forceFill([
        'id' => 123,
        'code' => 'NOT-20261229-0001',
        'type' => 'academica',
        'message' => 'Contenido de la notificación',
        'appointment_date' => '2026-12-30',
        'appointment_time' => '2026-12-30 10:30:00',
        'generated_date' => '2026-12-29',
    ]);
    $notification->setRelation('teacher', $teacher);
    $notification->setRelation('student', $student);

    Notification::send($recipient, new AcademicNotificationSent($notification));

    expect($recipient->notifications()->count())->toBe(1)
        ->and($recipient->unreadNotifications()->count())->toBe(1);

    $stored = $recipient->notifications()->firstOrFail();

    expect($stored->type)->toBe(AcademicNotificationSent::class)
        ->and($stored->data)->toMatchArray([
            'id' => 123,
            'code' => 'NOT-20261229-0001',
            'type' => 'academica',
            'message' => 'Contenido de la notificación',
            'teacher_name' => 'PEREZ JUAN',
            'student_name' => 'LOPEZ LUIS',
            'appointment_date' => '30/12/2026',
            'appointment_time' => '10:30',
            'generated_date' => '29/12/2026',
            'url' => '/system/teacher/notifications',
        ]);
});
