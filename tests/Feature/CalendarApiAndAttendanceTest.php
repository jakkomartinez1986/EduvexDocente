<?php

declare(strict_types=1);

use App\Actions\TeacherManagement\SaveAttendanceAction;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarDay;
use App\Models\Setting\YearSettings\CalendarEvent;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\TeacherManagement\Attendances\Attendance;
use App\Models\User;
use App\Services\AcademicYearService;
use App\Services\Api\V1\Configuration\ConfigurationService;
use App\Services\Api\V1\TeacherManagement\AttendanceRegistrationService;
use App\Services\TeacherManagement\AttendanceService;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
});

it('expone exam_start_date y exam_end_date en configuracion API y eventos en calendar.events', function (): void {
    $context = academicContext();
    /** @var User $user */
    $user = $context['teacher']->user;

    $context['trimester']->update([
        'exam_start_date' => '2026-11-02',
        'exam_end_date' => '2026-11-06',
        'status' => 1,
    ]);

    $emptyExamPeriod = AcademicPeriod::factory()->create([
        'year_id' => $context['year']->id,
        'trimester_name' => 'Segundo Trimestre sin examen',
        'exam_start_date' => null,
        'exam_end_date' => null,
        'status' => 1,
    ]);

    $otherYear = ScolarYear::factory()->create(['status' => 0]);
    CalendarEvent::factory()->create([
        'year_id' => $otherYear->id,
        'title' => 'Evento de otro año lectivo',
    ]);

    CalendarEvent::factory()->create([
        'year_id' => $context['year']->id,
        'trimester_id' => $context['trimester']->id,
        'title' => 'Jornada de Puertas Abiertas',
        'category' => 'academic',
        'start_date' => '2026-10-15',
        'end_date' => '2026-10-16',
        'location' => 'Campus principal',
        'is_non_working' => false,
    ]);

    CalendarDay::factory()->create([
        'year_id' => $context['year']->id,
        'date' => '2026-10-15',
        'is_holiday' => false,
        'activity' => 'Día cívico',
    ]);

    $response = $this->getJson('/api/v1/configuration', bearerTokenFor($user))->assertOk();

    $periods = $response->json('data.academic_period.periods');
    $byId = collect($periods)->keyBy('id');

    expect($byId[$context['trimester']->id]['exam_start_date'])->toBe('2026-11-02')
        ->and($byId[$context['trimester']->id]['exam_end_date'])->toBe('2026-11-06')
        ->and($byId[$emptyExamPeriod->id]['exam_start_date'])->toBeNull()
        ->and($byId[$emptyExamPeriod->id]['exam_end_date'])->toBeNull();

    $events = $response->json('data.calendar.events');
    expect($events)->toHaveCount(1)
        ->and($events[0])->toHaveKeys([
            'id', 'year_id', 'trimester_id', 'title', 'category', 'category_label',
            'start_date', 'end_date', 'description', 'location', 'is_non_working',
        ])
        ->and($events[0]['title'])->toBe('Jornada de Puertas Abiertas')
        ->and($events[0]['category'])->toBe('academic')
        ->and($events[0]['category_label'])->toBe('Académica')
        ->and($events[0]['start_date'])->toBe('2026-10-15')
        ->and($events[0]['end_date'])->toBe('2026-10-16')
        ->and($events[0]['location'])->toBe('Campus principal')
        ->and($events[0]['is_non_working'])->toBeFalse();

    $days = $response->json('data.calendar.days');
    expect($days)->toHaveCount(1)
        ->and($days[0]['date'])->toBe('2026-10-15')
        ->and($days[0]['activity'])->toBe('Día cívico')
        ->and(array_key_exists('synced_non_working', $days[0]))->toBeFalse();
});

it('cambia configuration_version al crear, editar y borrar eventos del año activo', function (): void {
    $context = academicContext();
    /** @var User $user */
    $user = $context['teacher']->user;
    $headers = bearerTokenFor($user);

    $v1 = (string) $this->getJson('/api/v1/configuration', $headers)
        ->assertOk()->json('data.configuration_version');

    $event = CalendarEvent::factory()->create([
        'year_id' => $context['year']->id,
        'title' => 'Jornada de Inducción',
    ]);

    $created = $this->getJson('/api/v1/configuration?version='.$v1, $headers)->assertOk();
    $v2 = (string) $created->json('data.configuration_version');
    expect($v2)->not->toBe($v1)
        ->and($created->json('data.calendar.events'))->toHaveCount(1);

    $notModified = $this->getJson('/api/v1/configuration?version='.$v2, $headers)->assertOk();
    $notModified->assertJsonPath('data', null)
        ->assertJsonPath('meta.not_modified', true);

    $event->update(['title' => 'Jornada de Inducción Nacional']);

    $updated = $this->getJson('/api/v1/configuration?version='.$v2, $headers)->assertOk();
    $v3 = (string) $updated->json('data.configuration_version');
    expect($v3)->not->toBe($v2)
        ->and($updated->json('data.calendar.events.0.title'))->toBe('Jornada de Inducción Nacional');

    $event->delete();

    $deleted = $this->getJson('/api/v1/configuration?version='.$v3, $headers)->assertOk();
    expect($deleted->json('data.configuration_version'))->not->toBe($v3)
        ->and($deleted->json('data.calendar.events'))->toBeArray()->toBeEmpty();
});

it('incluye fechas de examenes en academic_periods del paquete offline bootstrap', function (): void {
    $context = academicContext();
    $context['trimester']->update([
        'exam_start_date' => '2026-11-10',
        'exam_end_date' => '2026-11-13',
        'status' => 1,
    ]);

    $data = $this->getJson('/api/v1/settings/bootstrap', bearerTokenFor($context['teacher']->user))
        ->assertOk()
        ->json('data');

    $periods = collect($data['school_year']['academic_periods'])->keyBy('id');
    expect($periods[$context['trimester']->id]['exam_start_date'])->toBe('2026-11-10')
        ->and($periods[$context['trimester']->id]['exam_end_date'])->toBe('2026-11-13')
        ->and($data['school_year']['calendar_days'])->toBeArray();
});

it('devuelve calendar.events vacio cuando no hay año lectivo activo', function (): void {
    $inactiveYear = ScolarYear::factory()->create(['status' => 0, 'start_date' => '2024-09-01', 'end_date' => '2025-06-30']);
    CalendarEvent::factory()->create(['year_id' => $inactiveYear->id, 'title' => 'Evento año inactivo']);
    Cache::forget(AcademicYearService::cacheKey());

    $content = app(ConfigurationService::class)->content(User::factory()->create());

    expect($content['academic_period'])->toBeNull()
        ->and($content['calendar'])->toBe([
            'year_id' => null,
            'year_name' => null,
            'days' => [],
            'events' => [],
        ]);
});

function crossYearAttendanceContext(): array
{
    $ctx = syncContext();

    $otherYear = ScolarYear::factory()->create([
        'year_name' => '2024-2025',
        'start_date' => now()->subYear()->toDateString(),
        'end_date' => now()->addMonths(3)->toDateString(),
        'status' => 0,
    ]);

    return [...$ctx, 'otherYear' => $otherYear];
}

it('SaveAttendanceAction vincula CalendarDay del yearId indicado y nunca del otro año', function (): void {
    $ctx = crossYearAttendanceContext();
    $user = $ctx['teacher']->user;
    $this->actingAs($user);

    $date = now()->toDateString();
    $otherDay = CalendarDay::factory()->create(['year_id' => $ctx['otherYear']->id, 'date' => $date]);
    $correctDay = CalendarDay::factory()->create(['year_id' => $ctx['year']->id, 'date' => $date]);

    app(SaveAttendanceAction::class)->handle(
        $ctx['schedule']->id,
        $date,
        (int) $ctx['year']->id,
        (int) $user->id,
        [(int) $ctx['students'][0]->id => 'I'],
    );

    $row = Attendance::query()->where('student_id', $ctx['students'][0]->id)->whereDate('date', $date)->firstOrFail();
    expect((int) $row->calendarday_id)->toBe((int) $correctDay->id)
        ->and((int) $row->calendarday_id)->not->toBe((int) $otherDay->id)
        ->and((int) $row->year_id)->toBe((int) $ctx['year']->id);

    $onlyOtherDate = now()->addDays(2)->toDateString();
    CalendarDay::factory()->create(['year_id' => $ctx['otherYear']->id, 'date' => $onlyOtherDate]);

    app(SaveAttendanceAction::class)->handle(
        $ctx['schedule']->id,
        $onlyOtherDate,
        (int) $ctx['year']->id,
        (int) $user->id,
        [(int) $ctx['students'][1]->id => 'A'],
    );

    $onlyOtherRow = Attendance::query()->where('student_id', $ctx['students'][1]->id)->whereDate('date', $onlyOtherDate)->firstOrFail();
    expect($onlyOtherRow->calendarday_id)->toBeNull()
        ->and((int) $onlyOtherRow->year_id)->toBe((int) $ctx['year']->id);
});

it('AttendanceService y AttendanceRegistrationService respetan el año al resolver CalendarDay', function (): void {
    $ctx = crossYearAttendanceContext();
    $user = $ctx['teacher']->user;
    $this->actingAs($user);

    $serviceDate = now()->addDays(7)->toDateString();
    $otherDay1 = CalendarDay::factory()->create(['year_id' => $ctx['otherYear']->id, 'date' => $serviceDate]);
    $correctDay1 = CalendarDay::factory()->create(['year_id' => $ctx['year']->id, 'date' => $serviceDate]);

    app(AttendanceService::class)->saveAttendance(
        (int) $ctx['schedule']->id,
        $serviceDate,
        (int) $ctx['year']->id,
        (int) $user->id,
        [(int) $ctx['students'][0]->id => 'J'],
    );

    $row1 = Attendance::query()->where('student_id', $ctx['students'][0]->id)->whereDate('date', $serviceDate)->firstOrFail();
    expect((int) $row1->calendarday_id)->toBe((int) $correctDay1->id)
        ->and((int) $row1->calendarday_id)->not->toBe((int) $otherDay1->id);

    $apiDate = now()->addDays(9)->toDateString();
    $otherDay2 = CalendarDay::factory()->create(['year_id' => $ctx['otherYear']->id, 'date' => $apiDate]);
    $correctDay2 = CalendarDay::factory()->create(['year_id' => $ctx['year']->id, 'date' => $apiDate]);

    app(AttendanceRegistrationService::class)->register($ctx['teacher'], [
        'schedule_id' => $ctx['schedule']->id,
        'date' => $apiDate,
        'classtopic' => 'Asistencia API',
        'statuses' => [(string) $ctx['students'][2]->id => 'I'],
    ]);

    $row2 = Attendance::query()->where('student_id', $ctx['students'][2]->id)->whereDate('date', $apiDate)->firstOrFail();
    expect((int) $row2->calendarday_id)->toBe((int) $correctDay2->id)
        ->and((int) $row2->calendarday_id)->not->toBe((int) $otherDay2->id)
        ->and((int) $row2->year_id)->toBe((int) $ctx['year']->id);
});
