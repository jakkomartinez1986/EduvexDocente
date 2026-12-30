<?php

declare(strict_types=1);

use App\Jobs\SendChannelMessageJob;
use App\Models\Incidents\NotificationChannel;
use App\Models\Setting\Messaging\ChannelConfiguration;
use App\Models\StudentManagement\Academics\AcademicNotification;
use App\Models\User;
use App\Notifications\AcademicNotificationSent;
use App\Services\Messaging\ChannelStatusService;
use App\Services\Messaging\WaMeLinkService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

const UNIFIED_TEACHER_INCIDENTS = 'pages::system.teachers-management.teachers.incidents.index';
const UNIFIED_TUTOR_INCIDENTS = 'pages::system.teachers-management.tutors.incidents.index';
const UNIFIED_NOTIFICATIONS = 'pages::system.teachers-management.teachers.notifications.index';

beforeEach(fn () => Cache::flush());

function unifiedChannelsSchoolContext(): array
{
    $now = now();

    $yearId = DB::table('scolar_years')->insertGetId([
        'year_name' => '2025-2026',
        'start_date' => $now->copy()->subDays(60)->toDateString(),
        'end_date' => $now->copy()->addDays(120)->toDateString(),
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $periodId = DB::table('academic_periods')->insertGetId([
        'year_id' => $yearId,
        'trimester_name' => 'Trimestre I',
        'start_date' => $now->copy()->subDays(30)->toDateString(),
        'end_date' => $now->copy()->addDays(60)->toDateString(),
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $shiftId = DB::table('shifts')->insertGetId([
        'shift_name' => 'Matutina',
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $nivelId = DB::table('nivels')->insertGetId([
        'shift_id' => $shiftId,
        'nivel_name' => 'Bachillerato',
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $gradeId = DB::table('grades')->insertGetId([
        'nivel_id' => $nivelId,
        'grade_name' => '1° BT',
        'section' => 'A',
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $areaId = DB::table('areas')->insertGetId([
        'area_name' => 'Tecnología',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $subjectId = DB::table('subjects')->insertGetId([
        'area_id' => $areaId,
        'subject_name' => 'Programación',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    return compact('yearId', 'periodId', 'gradeId', 'subjectId');
}

function unifiedChannelsTeacher(): User
{
    $user = User::factory()->create();

    DB::table('teachers')->insert([
        'user_id' => $user->id,
        'teacher_code' => 'DOC-UNI-'.Str::random(8),
        'hire_date' => now()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $user;
}

function unifiedChannelsAdmin(): User
{
    $role = Role::firstOrCreate(
        ['name' => 'SUPER-ADMIN', 'guard_name' => 'web'],
        ['description' => 'Super Administrador'],
    );

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function unifiedChannelsStudentWithRep(array $ctx, array $repOverrides = []): array
{
    $now = now();

    $studentId = DB::table('students')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'student_code' => 'STU-UNI-'.Str::random(8),
        'enrollment_date' => $now->toDateString(),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('student_enrollments')->insert([
        'student_id' => $studentId,
        'grade_id' => $ctx['gradeId'],
        'year_id' => $ctx['yearId'],
        'enrollment_date' => $now->toDateString(),
        'status' => 'active',
        'academic_year' => '2025-2026',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $repUser = User::factory()->create(array_merge([
        'cellphone' => '0991 234-567',
        'phone' => '0991 234-567',
    ], $repOverrides));

    DB::table('representatives')->insert([
        'user_id' => $repUser->id,
        'student_id' => $studentId,
        'relationship' => 'Madre',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    return ['studentId' => $studentId, 'repUser' => $repUser];
}

function unifiedChannelsNotification(int $studentId, int $teacherId, array $ctx): AcademicNotification
{
    return AcademicNotification::create([
        'code' => 'NOT-UNI-'.strtoupper(Str::random(8)),
        'notification_number' => random_int(1, 90000),
        'type' => 'academico',
        'channel' => 'sistema',
        'student_id' => $studentId,
        'grade_id' => $ctx['gradeId'],
        'subject_id' => $ctx['subjectId'],
        'teacher_id' => $teacherId,
        'year_id' => $ctx['yearId'],
        'trimester_id' => $ctx['periodId'],
        'message' => 'Mensaje de prueba unificado',
        'generated_date' => now()->toDateString(),
    ]);
}

/**
 * @return array{teacherUser: User, teacherId: int, studentId: int, repUser: User, notification: AcademicNotification, ctx: array<string, int>}
 */
function unifiedChannelsBookContext(array $repOverrides = []): array
{
    $ctx = unifiedChannelsSchoolContext();
    $teacherUser = unifiedChannelsTeacher();
    $teacherId = (int) DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');

    $tutoriaAreaId = DB::table('areas')->insertGetId([
        'area_name' => 'Tutoría',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $tutoriaSubjectId = DB::table('subjects')->insertGetId([
        'area_id' => $tutoriaAreaId,
        'subject_name' => 'Acompañamiento integral en el aula',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('class_schedules')->insert([
        'year_id' => $ctx['yearId'],
        'teacher_id' => $teacherId,
        'subject_id' => $tutoriaSubjectId,
        'grade_id' => $ctx['gradeId'],
        'schedule_type' => 'clase',
        'day' => 'Lunes',
        'start_time' => '10:00',
        'end_time' => '11:00',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $studentData = unifiedChannelsStudentWithRep($ctx, $repOverrides);

    auth()->shouldUse('web');
    auth()->guard('web')->setUser($teacherUser);

    return [
        'teacherUser' => $teacherUser,
        'teacherId' => $teacherId,
        'studentId' => $studentData['studentId'],
        'repUser' => $studentData['repUser'],
        'notification' => unifiedChannelsNotification($studentData['studentId'], $teacherId, $ctx),
        'ctx' => $ctx,
    ];
}

function unifiedChannelsNextWeekday(): string
{
    $date = now()->addDay();
    while ($date->isWeekend()) {
        $date->addDay();
    }

    return $date->toDateString();
}

function unifiedChannelsJsEffects($component): string
{
    return collect($component->effects['xjs'] ?? [])
        ->pluck('expression')
        ->implode("\n");
}

function unifiedChannelsChannelStatus(int $notificationId, string $channel): ?string
{
    return NotificationChannel::where('notification_id', $notificationId)
        ->where('channel', $channel)
        ->value('status');
}

dataset('pantallas con canal whatsapp', [
    'incidencias docente' => [UNIFIED_TEACHER_INCIDENTS, 'sendNotificationChannel'],
    'incidencias tutor' => [UNIFIED_TUTOR_INCIDENTS, 'sendNotificationChannel'],
    'notificaciones docente' => [UNIFIED_NOTIFICATIONS, 'sendChannel'],
]);

dataset('libros de incidencias', [
    'incidencias docente' => [UNIFIED_TEACHER_INCIDENTS],
    'incidencias tutor' => [UNIFIED_TUTOR_INCIDENTS],
]);

test('whatsapp sin api abre whatsapp web por javascript y marca manual_opened en todas las pantallas', function (string $component, string $method) {
    Queue::fake();

    if ($component === UNIFIED_NOTIFICATIONS) {
        $ctx = unifiedChannelsSchoolContext();
        $teacherUser = unifiedChannelsTeacher();
        $teacherId = (int) DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
        $data = unifiedChannelsStudentWithRep($ctx);
        $notification = unifiedChannelsNotification($data['studentId'], $teacherId, $ctx);
        $this->actingAs(unifiedChannelsAdmin());
    } else {
        ['notification' => $notification] = unifiedChannelsBookContext();
        NotificationChannel::create([
            'notification_id' => $notification->id,
            'channel' => 'whatsapp',
            'status' => 'pending',
        ]);
    }

    $test = Livewire::test($component)->call($method, $notification->id, 'whatsapp');

    $js = unifiedChannelsJsEffects($test);
    expect($js)->toContain('https://wa.me/593991234567?text=')
        ->and($js)->toContain('window.open')
        ->and(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('manual_opened')
        ->and($notification->fresh()->sent_at)->not->toBeNull()
        ->and(NotificationChannel::where('notification_id', $notification->id)->where('channel', 'whatsapp')->count())->toBe(1);

    Queue::assertNotPushed(SendChannelMessageJob::class);
})->with('pantallas con canal whatsapp');

test('whatsapp con api habilitada encola job por api sin abrir ventana y mantiene estado queued', function (string $component, string $method) {
    if ($component === UNIFIED_NOTIFICATIONS) {
        $ctx = unifiedChannelsSchoolContext();
        $teacherUser = unifiedChannelsTeacher();
        $teacherId = (int) DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
        $data = unifiedChannelsStudentWithRep($ctx);
        $notification = unifiedChannelsNotification($data['studentId'], $teacherId, $ctx);
        $this->actingAs(unifiedChannelsAdmin());
    } else {
        ['notification' => $notification] = unifiedChannelsBookContext();
    }

    NotificationChannel::create([
        'notification_id' => $notification->id,
        'channel' => 'whatsapp',
        'status' => 'pending',
    ]);

    ChannelConfiguration::factory()->whatsapp()->enabled()->create();
    Cache::flush();
    Queue::fake([SendChannelMessageJob::class]);

    $test = Livewire::test($component)->call($method, $notification->id, 'whatsapp');

    $js = unifiedChannelsJsEffects($test);
    expect($js)->not->toContain('wa.me')
        ->and($js)->not->toContain('window.open')
        ->and(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('queued')
        ->and($notification->fresh()->sent_at)->not->toBeNull();

    Queue::assertPushed(SendChannelMessageJob::class, fn (SendChannelMessageJob $job): bool => $job->channel === 'whatsapp'
        && $job->to === '593991234567'
        && str_contains($job->message, 'Mensaje de prueba unificado'));
})->with('pantallas con canal whatsapp');

test('whatsapp reevalua la disponibilidad de la api en cada envio sin cachear estado viejo', function (string $component, string $method) {
    if ($component === UNIFIED_NOTIFICATIONS) {
        $ctx = unifiedChannelsSchoolContext();
        $teacherUser = unifiedChannelsTeacher();
        $teacherId = (int) DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
        $data = unifiedChannelsStudentWithRep($ctx);
        $notification = unifiedChannelsNotification($data['studentId'], $teacherId, $ctx);
        $this->actingAs(unifiedChannelsAdmin());
    } else {
        ['notification' => $notification] = unifiedChannelsBookContext();
    }

    Queue::fake();

    $test = Livewire::test($component);
    $test->call($method, $notification->id, 'whatsapp');

    expect(unifiedChannelsJsEffects($test))->toContain('window.open')
        ->and(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('manual_opened');

    ChannelConfiguration::factory()->whatsapp()->enabled()->create();
    Cache::flush();

    $test->call($method, $notification->id, 'whatsapp');

    expect(unifiedChannelsJsEffects($test))->not->toContain('wa.me')
        ->and(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('queued');
    Queue::assertPushed(SendChannelMessageJob::class, 1);

    ChannelConfiguration::query()->where('channel', ChannelConfiguration::CHANNEL_WHATSAPP)->update(['enabled' => false]);
    ChannelStatusService::forget(ChannelConfiguration::CHANNEL_WHATSAPP);

    $test->call($method, $notification->id, 'whatsapp');

    expect(unifiedChannelsJsEffects($test))->toContain('https://wa.me/593991234567?text=')
        ->and(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('manual_opened');
    Queue::assertPushed(SendChannelMessageJob::class, 1);
})->with('pantallas con canal whatsapp');

test('menu whatsapp del estudiante usa la ultima notificacion sin importar categoria y abre whatsapp web', function (string $component) {
    Queue::fake();

    ['studentId' => $studentId, 'notification' => $notification] = unifiedChannelsBookContext();

    $test = Livewire::test($component)
        ->set('category', 'asistencia')
        ->call('openWhatsAppForStudent', $studentId);

    expect(unifiedChannelsJsEffects($test))->toContain('https://wa.me/593991234567?text=')
        ->and(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('manual_opened');

    Queue::assertNotPushed(SendChannelMessageJob::class);
})->with('libros de incidencias');

test('menu whatsapp del estudiante con api habilitada encola job y no abre ventana', function (string $component) {
    ChannelConfiguration::factory()->whatsapp()->enabled()->create();
    Cache::flush();
    Queue::fake([SendChannelMessageJob::class]);

    ['studentId' => $studentId, 'notification' => $notification] = unifiedChannelsBookContext();

    $test = Livewire::test($component)->call('openWhatsAppForStudent', $studentId);

    expect(unifiedChannelsJsEffects($test))->not->toContain('wa.me')
        ->and(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('queued');

    Queue::assertPushed(SendChannelMessageJob::class, 1);
})->with('libros de incidencias');

test('guardar mas whatsapp desde modal envia por api cuando esta habilitada y abre web cuando no', function (string $component) {
    Notification::fake();
    Queue::fake();

    ['studentId' => $studentId, 'ctx' => $ctx] = unifiedChannelsBookContext();

    $formData = fn (): array => [
        'notifForm.type' => 'academico',
        'notifForm.message' => 'Citación desde modal unificado',
        'notifForm.motives' => ['Bajo rendimiento'],
        'notifForm.observation' => '',
        'notifForm.appointment_date' => unifiedChannelsNextWeekday(),
        'notifForm.appointment_time' => '10:00',
        'notifForm.channels' => ['email'],
        'selectedStudentId' => $studentId,
        ...($component === UNIFIED_TEACHER_INCIDENTS ? [
            'selectedGradeId' => $ctx['gradeId'],
            'selectedSubjectId' => $ctx['subjectId'],
        ] : []),
    ];

    $manualTest = Livewire::test($component)->set($formData())->call('saveNotificationThenWhatsApp');

    $manualTest->assertHasNoErrors()->assertSet('showNotificationModal', false);
    $manualNotification = AcademicNotification::latest('id')->firstOrFail();
    expect(unifiedChannelsChannelStatus($manualNotification->id, 'whatsapp'))->toBe('manual_opened')
        ->and(unifiedChannelsChannelStatus($manualNotification->id, 'email'))->toBe('sent')
        ->and(unifiedChannelsJsEffects($manualTest))->toContain('https://wa.me/593991234567?text=');
    Queue::assertNotPushed(SendChannelMessageJob::class);

    ChannelConfiguration::factory()->whatsapp()->enabled()->create();
    Cache::flush();

    $apiTest = Livewire::test($component)->set($formData())->call('saveNotificationThenWhatsApp');

    $apiTest->assertHasNoErrors()->assertSet('showNotificationModal', false);
    $apiNotification = AcademicNotification::latest('id')->firstOrFail();
    expect(unifiedChannelsChannelStatus($apiNotification->id, 'whatsapp'))->toBe('queued')
        ->and(unifiedChannelsJsEffects($apiTest))->not->toContain('wa.me');
    Queue::assertPushed(SendChannelMessageJob::class, 1);

    Notification::assertSentTimes(AcademicNotificationSent::class, 2);
})->with('libros de incidencias');

test('whatsapp sin celular registrado marca canal failed y no abre ventana ni encola', function (string $component, string $method) {
    Queue::fake();

    if ($component === UNIFIED_NOTIFICATIONS) {
        $ctx = unifiedChannelsSchoolContext();
        $teacherUser = unifiedChannelsTeacher();
        $teacherId = (int) DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
        $data = unifiedChannelsStudentWithRep($ctx, ['cellphone' => null, 'phone' => null]);
        $notification = unifiedChannelsNotification($data['studentId'], $teacherId, $ctx);
        $this->actingAs(unifiedChannelsAdmin());
    } else {
        ['notification' => $notification] = unifiedChannelsBookContext(['cellphone' => null, 'phone' => null]);
    }

    $test = Livewire::test($component)->call($method, $notification->id, 'whatsapp');

    expect(unifiedChannelsChannelStatus($notification->id, 'whatsapp'))->toBe('failed')
        ->and(unifiedChannelsJsEffects($test))->not->toContain('wa.me');
    Queue::assertNotPushed(SendChannelMessageJob::class);
})->with('pantallas con canal whatsapp');

test('telegram solo encola por api cuando esta habilitado y marca failed cuando no', function (string $component, string $method) {
    Queue::fake([SendChannelMessageJob::class]);

    if ($component === UNIFIED_NOTIFICATIONS) {
        $ctx = unifiedChannelsSchoolContext();
        $teacherUser = unifiedChannelsTeacher();
        $teacherId = (int) DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
        $data = unifiedChannelsStudentWithRep($ctx, ['telegram_chat_id' => '987654321']);
        $notification = unifiedChannelsNotification($data['studentId'], $teacherId, $ctx);
        $this->actingAs(unifiedChannelsAdmin());
    } else {
        ['notification' => $notification] = unifiedChannelsBookContext(['telegram_chat_id' => '987654321']);
    }

    $withoutApi = Livewire::test($component)->call($method, $notification->id, 'telegram');
    expect(unifiedChannelsChannelStatus($notification->id, 'telegram'))->toBe('failed');
    Queue::assertNotPushed(SendChannelMessageJob::class);

    ChannelConfiguration::factory()->telegram()->enabled()->create();
    Cache::flush();

    $withApi = Livewire::test($component)->call($method, $notification->id, 'telegram');
    expect(unifiedChannelsChannelStatus($notification->id, 'telegram'))->toBe('queued')
        ->and($notification->fresh()->sent_at)->not->toBeNull();

    Queue::assertPushed(SendChannelMessageJob::class, fn (SendChannelMessageJob $job): bool => $job->channel === 'telegram' && $job->to === '987654321');
})->with('pantallas con canal whatsapp');

test('telegram sin chat vinculado marca failed incluso con api habilitada', function (string $component, string $method) {
    ChannelConfiguration::factory()->telegram()->enabled()->create();
    Cache::flush();
    Queue::fake([SendChannelMessageJob::class]);

    if ($component === UNIFIED_NOTIFICATIONS) {
        $ctx = unifiedChannelsSchoolContext();
        $teacherUser = unifiedChannelsTeacher();
        $teacherId = (int) DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
        $data = unifiedChannelsStudentWithRep($ctx, ['telegram_chat_id' => null]);
        $notification = unifiedChannelsNotification($data['studentId'], $teacherId, $ctx);
        $this->actingAs(unifiedChannelsAdmin());
    } else {
        ['notification' => $notification] = unifiedChannelsBookContext(['telegram_chat_id' => null]);
    }

    Livewire::test($component)->call($method, $notification->id, 'telegram');

    expect(unifiedChannelsChannelStatus($notification->id, 'telegram'))->toBe('failed');
    Queue::assertNotPushed(SendChannelMessageJob::class);
})->with('pantallas con canal whatsapp');

test('wa me link service genera script js seguro con multiples enlaces', function () {
    $script = app(WaMeLinkService::class)->manualOpenScript([
        'https://wa.me/593991234567?text=Hola%20%F0%9F%91%8B',
        '',
        'https://wa.me/593999999999?text=Dos',
    ]);

    expect($script)->toContain('window.open(url, \'_blank\')')
        ->and($script)->toContain('https://wa.me/593991234567?text=')
        ->and($script)->toContain('https://wa.me/593999999999?text=')
        ->and(substr_count($script, 'https://wa.me/'))->toBe(2);
});
