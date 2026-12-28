<?php

declare(strict_types=1);

use App\Jobs\SendAutomaticTeacherNotifications;
use App\Jobs\SendChannelMessageJob;
use App\Models\Academic\GradeBook\Summaries\Subjects\Activity;
use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Identity\Users\Representative;
use App\Models\Identity\Users\Student;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\Messaging\ChannelConfiguration;
use App\Models\Setting\Messaging\TeacherAutoNotificationPreference;
use App\Models\StudentManagement\Academics\HomeworkPending;
use App\Models\User;
use App\Services\Messaging\AutomaticNotificationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Cache::flush();
    Queue::fake([SendChannelMessageJob::class]);
});

function autoNotificationContext(): array
{
    $ctx = academicContext();

    $representativeUser = User::factory()->create([
        'email' => 'representante-auto@example.com',
        'cellphone' => '0991234567',
        'telegram_chat_id' => '987654321',
    ]);

    $student = Student::factory()->create();
    StudentEnrollment::factory()->create([
        'student_id' => $student->id,
        'grade_id' => $ctx['grade']->id,
        'year_id' => $ctx['year']->id,
        'academic_year' => $ctx['year']->year_name,
    ]);

    Representative::factory()->create([
        'student_id' => $student->id,
        'user_id' => $representativeUser->id,
    ]);

    return [...$ctx, 'student' => $student, 'representativeUser' => $representativeUser];
}

function autoPending(array $attributes = [], ?array $ctx = null): HomeworkPending
{
    $ctx ??= autoNotificationContext();

    return HomeworkPending::create(array_merge([
        'student_id' => $ctx['student']->id,
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'teacher_id' => $ctx['teacher']->id,
        'year_id' => $ctx['year']->id,
        'trimester_id' => $ctx['trimester']->id,
        'activity_id' => null,
        'description' => 'Tarea no presentada: Trabajo de clase',
        'due_date' => today(),
        'status' => 'not_submitted',
        'notified_at' => null,
    ], $attributes));
}

function autoAdminUser(): User
{
    $role = Role::firstOrCreate(
        ['name' => 'SUPER-ADMIN', 'guard_name' => 'web'],
        ['description' => 'Super Administrador'],
    );
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('sends the automatic summary to representatives only through active channels and defaults to weekly', function (): void {
    $ctx = autoNotificationContext();
    $pending = autoPending([
        'student_id' => $ctx['student']->id,
        'teacher_id' => $ctx['teacher']->id,
        'year_id' => $ctx['year']->id,
    ], $ctx);

    ChannelConfiguration::factory()->email()->enabled()->create();
    ChannelConfiguration::factory()->whatsapp()->enabled()->create();
    ChannelConfiguration::factory()->telegram()->create();

    SendAutomaticTeacherNotifications::dispatchSync();

    Queue::assertPushed(SendChannelMessageJob::class, 2);

    $jobs = Queue::pushed(SendChannelMessageJob::class);
    $channels = $jobs->map(fn (SendChannelMessageJob $job): string => $job->channel)->all();
    $destinations = $jobs->mapWithKeys(fn (SendChannelMessageJob $job): array => [$job->channel => $job->to])->all();

    expect($channels)->toContain('email', 'whatsapp')
        ->and($channels)->not->toContain('telegram')
        ->and($destinations['email'])->toBe('representante-auto@example.com')
        ->and($destinations['whatsapp'])->toBe('593991234567')
        ->and($jobs->first()->message)->toContain('Actividades pendientes')
        ->and($jobs->first()->message)->toContain('Tarea no presentada: Trabajo de clase')
        ->and($pending->fresh()->notified_at)->not->toBeNull();

    $preference = TeacherAutoNotificationPreference::where('teacher_id', $ctx['teacher']->id)->firstOrFail();
    expect($preference->is_active)->toBeTrue()
        ->and($preference->frequency)->toBe('weekly')
        ->and($preference->last_sent_at)->not->toBeNull();

    Queue::fake();
    SendAutomaticTeacherNotifications::dispatchSync();
    Queue::assertNotPushed(SendChannelMessageJob::class);
});

it('does not resend notified pendings, marks delivered ones as submitted and sends only new pendings', function (): void {
    $ctx = autoNotificationContext();

    ChannelConfiguration::factory()->email()->enabled()->create();

    $alreadyNotified = autoPending([
        'student_id' => $ctx['student']->id,
        'teacher_id' => $ctx['teacher']->id,
        'year_id' => $ctx['year']->id,
        'description' => 'Tarea ya notificada',
        'notified_at' => now()->subDays(3),
    ], $ctx);

    $newPending = autoPending([
        'student_id' => $ctx['student']->id,
        'teacher_id' => $ctx['teacher']->id,
        'year_id' => $ctx['year']->id,
        'description' => 'Tarea nueva pendiente',
    ], $ctx);

    $block = AssessmentBlock::factory()->create([
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
        'year_id' => $ctx['year']->id,
        'teacher_id' => $ctx['teacher']->id,
    ]);
    $activity = Activity::factory()->create(['assessment_block_id' => $block->id]);
    $delivered = autoPending([
        'student_id' => $ctx['student']->id,
        'teacher_id' => $ctx['teacher']->id,
        'year_id' => $ctx['year']->id,
        'activity_id' => $activity->id,
        'description' => 'Tarea ya entregada',
    ], $ctx);
    ActivityGrade::factory()->create([
        'activity_id' => $activity->id,
        'student_id' => $ctx['student']->id,
        'grade' => 9.5,
    ]);

    app(AutomaticNotificationService::class)->dispatchForTeacher($ctx['teacher'], $ctx['year']->id);

    Queue::assertPushed(SendChannelMessageJob::class, 1);
    $message = Queue::pushed(SendChannelMessageJob::class)->first()->message;

    expect($message)->toContain('Tarea nueva pendiente')
        ->and($message)->not->toContain('Tarea ya notificada')
        ->and($message)->not->toContain('Tarea ya entregada')
        ->and($delivered->fresh()->status)->toBe('submitted')
        ->and($delivered->fresh()->notified_at)->not->toBeNull()
        ->and($newPending->fresh()->notified_at)->not->toBeNull()
        ->and($alreadyNotified->fresh()->notified_at?->toDateString())->toBe(now()->subDays(3)->toDateString());
});

it('respects the teacher enabled toggle and daily or weekly frequency', function (): void {
    $ctx = autoNotificationContext();
    ChannelConfiguration::factory()->email()->enabled()->create();
    autoPending([
        'student_id' => $ctx['student']->id,
        'teacher_id' => $ctx['teacher']->id,
        'year_id' => $ctx['year']->id,
    ], $ctx);

    TeacherAutoNotificationPreference::create([
        'teacher_id' => $ctx['teacher']->id,
        'is_active' => false,
        'frequency' => 'daily',
    ]);

    app(AutomaticNotificationService::class)->dispatchForTeacher($ctx['teacher'], $ctx['year']->id);
    Queue::assertNotPushed(SendChannelMessageJob::class);

    TeacherAutoNotificationPreference::where('teacher_id', $ctx['teacher']->id)->update([
        'is_active' => true,
        'last_sent_at' => now(),
    ]);

    app(AutomaticNotificationService::class)->dispatchForTeacher($ctx['teacher'], $ctx['year']->id);
    Queue::assertNotPushed(SendChannelMessageJob::class);

    TeacherAutoNotificationPreference::where('teacher_id', $ctx['teacher']->id)->update([
        'last_sent_at' => now()->subDay(),
    ]);

    app(AutomaticNotificationService::class)->dispatchForTeacher($ctx['teacher'], $ctx['year']->id);
    Queue::assertPushed(SendChannelMessageJob::class, 1);
});

it('sends low performance digest only when the detected students change', function (): void {
    $ctx = syncGradebookContext();
    ChannelConfiguration::factory()->email()->enabled()->create();

    $student = $ctx['students']->first();
    ActivityGrade::factory()->create([
        'activity_id' => $ctx['activity']->id,
        'student_id' => $student->id,
        'grade' => 5.0,
    ]);
    Representative::factory()->create(['student_id' => $student->id]);

    app(AutomaticNotificationService::class)->dispatchForTeacher($ctx['teacher'], $ctx['year']->id);
    Queue::assertPushed(SendChannelMessageJob::class, 1);

    Queue::fake();
    TeacherAutoNotificationPreference::where('teacher_id', $ctx['teacher']->id)->update([
        'last_sent_at' => now()->subDay(),
        'frequency' => 'daily',
    ]);

    app(AutomaticNotificationService::class)->dispatchForTeacher($ctx['teacher'], $ctx['year']->id);
    Queue::assertNotPushed(SendChannelMessageJob::class);

    $secondStudent = $ctx['students'][1];
    ActivityGrade::factory()->create([
        'activity_id' => $ctx['activity']->id,
        'student_id' => $secondStudent->id,
        'grade' => 4.0,
    ]);
    Representative::factory()->create(['student_id' => $secondStudent->id]);
    TeacherAutoNotificationPreference::where('teacher_id', $ctx['teacher']->id)->update([
        'last_sent_at' => now()->subDays(2),
    ]);

    app(AutomaticNotificationService::class)->dispatchForTeacher($ctx['teacher'], $ctx['year']->id);
    Queue::assertPushed(SendChannelMessageJob::class, 2);
    expect(Queue::pushed(SendChannelMessageJob::class)->first()->message)->toContain('Bajo rendimiento académico');
});

it('lets admins configure and toggle automatic notifications per teacher', function (): void {
    $ctx = autoNotificationContext();
    $admin = autoAdminUser();
    Cache::flush();

    Livewire::actingAs($admin)
        ->test('pages::system.teachers-management.teachers.notifications.index')
        ->assertSet('autoFrequency', 'weekly')
        ->assertSet('autoIsActive', true)
        ->set('autoFrequency', 'daily')
        ->set('autoChannels', ['email'])
        ->call('saveAutoPreference')
        ->assertHasNoErrors();

    $preference = TeacherAutoNotificationPreference::where('teacher_id', $ctx['teacher']->id)->firstOrFail();
    expect($preference->frequency)->toBe('daily')
        ->and($preference->channels)->toBe(['email'])
        ->and($preference->is_active)->toBeTrue();

    Livewire::actingAs($admin)
        ->test('pages::system.teachers-management.teachers.notifications.index')
        ->call('toggleAutoTeacher', $ctx['teacher']->id);

    expect($preference->fresh()->is_active)->toBeFalse();
});
