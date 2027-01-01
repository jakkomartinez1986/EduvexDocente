<?php

require_once __DIR__.'/IncidentsBookTest.php';
require_once __DIR__.'/TutorIncidentsBookTest.php';

use App\Models\Setting\EducationalSettings\School;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

function resolveCompiledTutorAttendanceBookClass(): object
{
    $compiled = collect(glob(storage_path('framework/views/livewire/classes/*.php')))
        ->filter(fn ($f) => str_contains((string) file_get_contents($f), 'Libro de Asistencias del Grado'))
        ->sortByDesc(fn ($f) => filemtime($f))
        ->first();

    expect($compiled)->not->toBeNull();

    return require $compiled;
}

function seedTutorAttendanceSubjectSchedule(array $ctx, int $subjectId): int
{
    return DB::table('class_schedules')->insertGetId([
        'year_id' => $ctx['yearId'],
        'teacher_id' => DB::table('teachers')->where('user_id', auth()->id())->value('id'),
        'subject_id' => $subjectId,
        'grade_id' => $ctx['gradeId'],
        'schedule_type' => 'clase',
        'day' => 'Martes',
        'start_time' => '08:00',
        'end_time' => '09:00',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('el pdf del libro de asistencias del tutor se genera sin error 500', function () {
    Cache::flush();
    School::factory()->create();
    Role::firstOrCreate(
        ['name' => 'INSPECTOR', 'guard_name' => 'web'],
        ['description' => 'Inspector'],
    );

    $ctx = seedIncidentsSchoolContext();
    $tutorUser = seedIncidentsTeacher();
    $this->actingAs($tutorUser);
    seedTutorAssignment($ctx);
    seedTutorAttendanceSubjectSchedule($ctx, $ctx['subjectId']);

    $studentId = seedIncidentsStudent('TUT-ASIST-1');
    enrollIncidentsStudent($studentId, $ctx);
    $scheduleId = DB::table('class_schedules')->where('subject_id', $ctx['subjectId'])->value('id');
    DB::table('attendances')->insert([
        'student_id' => $studentId,
        'class_schedule_id' => $scheduleId,
        'date' => now()->toDateString(),
        'status' => 'I',
        'year_id' => $ctx['yearId'],
        'recorded_by' => $tutorUser->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->get('/system/teacher/tutor-attendance-book')->assertOk();

    $instance = resolveCompiledTutorAttendanceBookClass();
    $instance->mount();

    $response = $instance->downloadPdf();

    expect($response->getStatusCode())->toBe(200);
});

test('el libro de asistencias del tutor excluye estudiantes con cuenta inactiva', function () {
    Cache::flush();
    School::factory()->create();

    $ctx = seedIncidentsSchoolContext();
    $tutorUser = seedIncidentsTeacher();
    $this->actingAs($tutorUser);
    seedTutorAssignment($ctx);
    seedTutorAttendanceSubjectSchedule($ctx, $ctx['subjectId']);

    $activeId = seedIncidentsStudent('TUT-ACT-1');
    enrollIncidentsStudent($activeId, $ctx);

    $inactiveId = seedIncidentsStudent('TUT-INA-1');
    enrollIncidentsStudent($inactiveId, $ctx);
    DB::table('users')->where('id', DB::table('students')->where('id', $inactiveId)->value('user_id'))
        ->update(['status' => 0]);

    $this->get('/system/teacher/tutor-attendance-book')->assertOk();

    $instance = resolveCompiledTutorAttendanceBookClass();
    $instance->mount();

    $codes = collect($instance->attendanceMatrix['students'])->pluck('code');

    expect($codes)->toContain('TUT-ACT-1')
        ->and($codes)->not->toContain('TUT-INA-1');
});

test('el filtro de meses y el desglose por semana corresponden al trimestre seleccionado', function () {
    $this->travelTo('2025-12-15 10:00:00');
    Cache::flush();
    School::factory()->create();

    $ctx = seedIncidentsSchoolContext();
    $tutorUser = seedIncidentsTeacher();
    $this->actingAs($tutorUser);
    seedTutorAssignment($ctx);
    seedTutorAttendanceSubjectSchedule($ctx, $ctx['subjectId']);

    $studentId = seedIncidentsStudent('TUT-DESG-1');
    enrollIncidentsStudent($studentId, $ctx);
    $scheduleId = DB::table('class_schedules')->where('subject_id', $ctx['subjectId'])->value('id');
    DB::table('attendances')->insert([
        'student_id' => $studentId,
        'class_schedule_id' => $scheduleId,
        'date' => now()->toDateString(),
        'status' => 'I',
        'year_id' => $ctx['yearId'],
        'recorded_by' => $tutorUser->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->get('/system/teacher/tutor-attendance-book')->assertOk();

    $instance = resolveCompiledTutorAttendanceBookClass();
    $instance->mount();

    expect(collect($instance->getMonthOptions())->pluck('label')->all())
        ->toBe(['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']);

    $instance->filterTrimester = (string) $ctx['periodId'];

    $monthLabels = collect($instance->getMonthOptions())->pluck('label')->all();
    expect($monthLabels)->toContain('Noviembre')
        ->and($monthLabels)->toContain('Diciembre')
        ->and($monthLabels)->toContain('Enero')
        ->and($monthLabels)->toContain('Febrero')
        ->and($monthLabels)->not->toContain('Marzo')
        ->and($monthLabels)->not->toContain('Octubre');

    $columns = collect($instance->getPeriodBreakdown()['columns']);
    expect($columns)->not->toBeEmpty()
        ->and($columns->every(fn ($c) => str_contains((string) $c['label'], 'S')))->toBeTrue();

    $studentBreakdown = collect($instance->getPeriodBreakdown()['students'])->firstWhere('code', 'TUT-DESG-1');
    expect(collect($studentBreakdown['columns'])->sum('i'))->toBe(1)
        ->and($instance->getPeriodBreakdown()['total_i'])->toBe(1);

    $instance->filterMonth = (string) now()->month;
    $monthColumns = collect($instance->getPeriodBreakdown()['columns']);
    $spanishMonth = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'][now()->month];
    expect($monthColumns)->not->toBeEmpty()
        ->and($monthColumns->every(fn ($c) => str_contains($c['label'], $spanishMonth)))->toBeTrue();
});
