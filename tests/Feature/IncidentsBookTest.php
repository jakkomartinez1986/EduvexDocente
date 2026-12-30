<?php

use App\Models\Setting\EducationalSettings\Grade;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

const INCIDENTS_COMPONENT = 'pages::system.teachers-management.teachers.incidents.index';

function seedIncidentsSchoolContext(): array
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

function seedIncidentsTeacher(): User
{
    $teacherUser = User::factory()->create();

    $teacherId = DB::table('teachers')->insertGetId([
        'user_id' => $teacherUser->id,
        'teacher_code' => 'DOC-'.uniqid(),
        'hire_date' => now()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $teacherUser->teacher_id = $teacherId;

    return $teacherUser;
}

function seedIncidentsStudent(string $code): int
{
    $studentUser = User::factory()->create();

    return DB::table('students')->insertGetId([
        'user_id' => $studentUser->id,
        'student_code' => $code,
        'enrollment_date' => now()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function seedIncidentsSchedule(int $teacherUserId, int $teacherId, array $ctx): int
{
    return DB::table('class_schedules')->insertGetId([
        'year_id' => $ctx['yearId'],
        'teacher_id' => $teacherId,
        'subject_id' => $ctx['subjectId'],
        'grade_id' => $ctx['gradeId'],
        'schedule_type' => 'clase',
        'day' => 'Lunes',
        'start_time' => '08:00',
        'end_time' => '09:00',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function enrollIncidentsStudent(int $studentId, array $ctx): void
{
    DB::table('student_enrollments')->insert([
        'student_id' => $studentId,
        'grade_id' => $ctx['gradeId'],
        'year_id' => $ctx['yearId'],
        'enrollment_date' => now()->toDateString(),
        'status' => 'active',
        'academic_year' => '2025-2026',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function seedPendingHomework(int $studentId, int $teacherId, array $ctx): void
{
    DB::table('homework_pendings')->insert([
        'student_id' => $studentId,
        'subject_id' => $ctx['subjectId'],
        'grade_id' => $ctx['gradeId'],
        'teacher_id' => $teacherId,
        'year_id' => $ctx['yearId'],
        'trimester_id' => $ctx['periodId'],
        'description' => 'Tarea pendiente de prueba',
        'due_date' => now()->subDay()->toDateString(),
        'status' => 'not_submitted',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function seedAcademicNotification(int $studentId, int $teacherId, array $ctx): void
{
    DB::table('academic_notifications')->insert([
        'code' => 'NOT-'.uniqid(),
        'notification_number' => 1,
        'type' => 'academico',
        'channel' => 'sistema',
        'student_id' => $studentId,
        'grade_id' => $ctx['gradeId'],
        'subject_id' => $ctx['subjectId'],
        'teacher_id' => $teacherId,
        'year_id' => $ctx['yearId'],
        'trimester_id' => $ctx['periodId'],
        'message' => 'Notificación de prueba',
        'generated_date' => now()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function seedIncidentIntervention(int $studentId, int $teacherId, array $ctx): int
{
    return DB::table('incident_interventions')->insertGetId([
        'type' => 'academico',
        'action_type' => 'Refuerzo académico',
        'student_id' => $studentId,
        'teacher_id' => $teacherId,
        'grade_id' => $ctx['gradeId'],
        'year_id' => $ctx['yearId'],
        'trimester_id' => $ctx['periodId'],
        'date' => now()->toDateString(),
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('el libro de incidencias carga para un docente con asignaciones', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    $this->actingAs($teacherUser)
        ->get('/system/teacher/incidents')
        ->assertOk()
        ->assertSee('Libro de Incidencias');
});

test('getNextBusinessDay salta el fin de semana sin bucle infinito', function () {
    $seeded = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $this->actingAs($teacherUser);

    Carbon::setTestNow(Carbon::parse('2026-08-21 10:00:00'));

    try {
        $next = Livewire::test(INCIDENTS_COMPONENT)
            ->instance()
            ->getNextBusinessDay();

        expect($next)->toBe('2026-08-24');
    } finally {
        Carbon::setTestNow();
    }
});

test('las tres categorias renderizan sin errores incluida asistencia', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    $studentA = seedIncidentsStudent('EST-A-001');
    enrollIncidentsStudent($studentA, $ctx);
    seedPendingHomework($studentA, $teacherId, $ctx);
    seedAcademicNotification($studentA, $teacherId, $ctx);

    $this->actingAs($teacherUser);

    $component = Livewire::test(INCIDENTS_COMPONENT);

    $component->set('category', 'comportamentales')->assertSuccessful();
    $component->call('setCategory', 'asistencia')->assertSuccessful();

    expect($component->get('tab'))->toBe('asistencia_list');
});

test('el selector de grado muestra grado, seccion y jornada', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    $grade = Grade::with('nivel.shift')->findOrFail($ctx['gradeId']);
    $label = $grade->grade_name.' - '.$grade->section.' - '.$grade->nivel->shift->shift_name;

    $this->actingAs($teacherUser);

    Livewire::test(INCIDENTS_COMPONENT)->assertSee($label);
});

test('el selector de asignatura se filtra por el grado seleccionado', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    $now = now();
    $nivelId = DB::table('grades')->where('id', $ctx['gradeId'])->value('nivel_id');

    $otherGradeId = DB::table('grades')->insertGetId([
        'nivel_id' => $nivelId,
        'grade_name' => '2° BT',
        'section' => 'B',
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $otherSubjectId = DB::table('subjects')->insertGetId([
        'area_id' => DB::table('subjects')->where('id', $ctx['subjectId'])->value('area_id'),
        'subject_name' => 'Matemáticas',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('class_schedules')->insert([
        'year_id' => $ctx['yearId'],
        'teacher_id' => $teacherId,
        'subject_id' => $otherSubjectId,
        'grade_id' => $otherGradeId,
        'schedule_type' => 'clase',
        'day' => 'Martes',
        'start_time' => '09:00',
        'end_time' => '10:00',
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->actingAs($teacherUser);

    Livewire::test(INCIDENTS_COMPONENT)
        ->assertSee('Programación')
        ->assertSee('Matemáticas')
        ->set('filterGradeId', $ctx['gradeId'])
        ->assertSee('Programación')
        ->assertDontSee('Matemáticas')
        ->assertSet('filterSubjectId', null);
});

test('los estudiantes no se duplican cuando una asignatura tiene varios bloques horarios', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    DB::table('class_schedules')->insert([
        'year_id' => $ctx['yearId'],
        'teacher_id' => $teacherId,
        'subject_id' => $ctx['subjectId'],
        'grade_id' => $ctx['gradeId'],
        'schedule_type' => 'clase',
        'day' => 'Miércoles',
        'start_time' => '08:00',
        'end_time' => '09:00',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $studentId = seedIncidentsStudent('EST-DUP-001');
    enrollIncidentsStudent($studentId, $ctx);
    seedPendingHomework($studentId, $teacherId, $ctx);

    $this->actingAs($teacherUser);

    $results = Livewire::test(INCIDENTS_COMPONENT)
        ->set('filterGradeId', $ctx['gradeId'])
        ->call('buscar')
        ->instance()
        ->getDetectStudentsProperty();

    expect($results)->toHaveCount(1);
});

test('el detector de incidencias excluye cuentas inactivas aunque su matrícula siga activa', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    $activeStudentId = seedIncidentsStudent('EST-ACT-001');
    enrollIncidentsStudent($activeStudentId, $ctx);
    seedPendingHomework($activeStudentId, $teacherId, $ctx);

    $inactiveStudentId = seedIncidentsStudent('EST-INACT-001');
    enrollIncidentsStudent($inactiveStudentId, $ctx);
    $inactiveUserId = DB::table('students')->where('id', $inactiveStudentId)->value('user_id');
    DB::table('users')->where('id', $inactiveUserId)->update(['status' => 0]);
    seedPendingHomework($inactiveStudentId, $teacherId, $ctx);

    $this->actingAs($teacherUser);

    $results = Livewire::test(INCIDENTS_COMPONENT)
        ->set('filterGradeId', $ctx['gradeId'])
        ->call('buscar')
        ->instance()
        ->getDetectStudentsProperty();

    expect($results)->toHaveCount(1);
});

test('los datos no se cargan hasta presionar Buscar y las consultas se mantienen acotadas', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    foreach (range(1, 8) as $i) {
        $studentId = seedIncidentsStudent("EST-N-{$i}");
        enrollIncidentsStudent($studentId, $ctx);
        seedPendingHomework($studentId, $teacherId, $ctx);
    }

    $this->actingAs($teacherUser);

    DB::enableQueryLog();

    $component = Livewire::test(INCIDENTS_COMPONENT)
        ->assertSuccessful()
        ->assertSee(__('Escriba el nombre del estudiante y presione Buscar, o filtre por curso y asignatura'))
        ->assertDontSee('EST-N-1');

    expect(count(DB::getQueryLog()))->toBeLessThan(55);

    DB::flushQueryLog();

    $component
        ->set('filterGradeId', $ctx['gradeId'])
        ->set('filterSubjectId', $ctx['subjectId'])
        ->call('buscar')
        ->assertSuccessful()
        ->assertSee('EST-N-1');

    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBeLessThan(45);

    Livewire::test(INCIDENTS_COMPONENT)
        ->set('filterTrimesterId', null)
        ->call('buscar')
        ->assertHasErrors('buscar');

    $component
        ->set('filterGradeId', null)
        ->set('filterSubjectId', null)
        ->set('search', 'EST-N-3')
        ->call('buscar')
        ->assertSuccessful()
        ->assertSee('EST-N-3');
});

test('el mensaje y la notificacion usan el trimestre seleccionado para el bajo rendimiento', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    $now = now();
    $trimestreIIId = DB::table('academic_periods')->insertGetId([
        'year_id' => $ctx['yearId'],
        'trimester_name' => 'Trimestre II',
        'start_date' => $now->copy()->addDays(70)->toDateString(),
        'end_date' => $now->copy()->addDays(140)->toDateString(),
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $studentId = seedIncidentsStudent('EST-TRI-1');
    enrollIncidentsStudent($studentId, $ctx);

    foreach ([[$ctx['periodId'], 8.5], [$trimestreIIId, 3.8]] as [$trimesterId, $grade]) {
        $blockId = DB::table('assessment_blocks')->insertGetId([
            'subject_id' => $ctx['subjectId'],
            'grade_id' => $ctx['gradeId'],
            'trimester_id' => $trimesterId,
            'year_id' => $ctx['yearId'],
            'teacher_id' => $teacherId,
            'name' => 'Bloque '.$trimesterId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $activityId = DB::table('activities')->insertGetId([
            'assessment_block_id' => $blockId,
            'name' => 'Actividad '.$trimesterId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('activity_grades')->insert([
            'activity_id' => $activityId,
            'student_id' => $studentId,
            'grade' => $grade,
            'recorded_by' => $teacherUser->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    $this->actingAs($teacherUser);

    $component = Livewire::test(INCIDENTS_COMPONENT)
        ->set('filterTrimesterId', $trimestreIIId)
        ->call('openNotificationModal', $studentId, $ctx['subjectId'], $ctx['gradeId'], '1° BT A');

    $message = $component->instance()->notifForm['message'];

    expect($message)->toContain('Promedio formativo: 3.8/10')
        ->and($message)->not->toContain('8.5');

    $nextBusinessDay = $component->instance()->getNextBusinessDay();
    $component->set('notifForm.motives', ['Bajo rendimiento académico'])
        ->set('notifForm.appointment_date', $nextBusinessDay)
        ->call('saveNotification')
        ->assertHasNoErrors();

    expect(DB::table('academic_notifications')->latest('id')->value('trimester_id'))->toBe($trimestreIIId);
});

test('seleccionar trimestre muestra las incidencias de ese trimestre sin elegir grado ni asignatura', function () {
    $ctx = seedIncidentsSchoolContext();
    $teacherUser = seedIncidentsTeacher();
    $teacherId = DB::table('teachers')->where('user_id', $teacherUser->id)->value('id');
    seedIncidentsSchedule($teacherUser->id, $teacherId, $ctx);

    $now = now();
    $trimestreIIId = DB::table('academic_periods')->insertGetId([
        'year_id' => $ctx['yearId'],
        'trimester_name' => 'Trimestre II',
        'start_date' => $now->copy()->addDays(70)->toDateString(),
        'end_date' => $now->copy()->addDays(140)->toDateString(),
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $studentA = seedIncidentsStudent('EST-TRIA-A');
    enrollIncidentsStudent($studentA, $ctx);
    seedAcademicNotification($studentA, $teacherId, $ctx);

    DB::table('academic_notifications')->insert([
        'code' => 'NOT-TRIA-T2',
        'notification_number' => 2,
        'type' => 'academico',
        'channel' => 'sistema',
        'student_id' => $studentA,
        'grade_id' => $ctx['gradeId'],
        'subject_id' => $ctx['subjectId'],
        'teacher_id' => $teacherId,
        'year_id' => $ctx['yearId'],
        'trimester_id' => $trimestreIIId,
        'message' => 'Notificación T2 de estudiante A',
        'generated_date' => now()->toDateString(),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $studentB = seedIncidentsStudent('EST-TRIB-B');
    enrollIncidentsStudent($studentB, $ctx);
    seedAcademicNotification($studentB, $teacherId, $ctx);

    $this->actingAs($teacherUser);

    $component = Livewire::test(INCIDENTS_COMPONENT)
        ->assertSet('searched', false)
        ->assertDontSee('EST-TRIA-A')
        ->set('filterTrimesterId', (string) $trimestreIIId)
        ->assertSet('searched', true)
        ->assertHasNoErrors('buscar')
        ->assertSee('EST-TRIA-A')
        ->assertDontSee('EST-TRIB-B');

    $rowsT2 = $component->instance()->getDetectStudentsProperty();
    expect($rowsT2)->toHaveCount(1)
        ->and($rowsT2->first()->incidentCount)->toBe(1)
        ->and($rowsT2->first()->student->student_code)->toBe('EST-TRIA-A');

    $component->set('filterTrimesterId', $ctx['periodId'])
        ->assertSet('searched', true)
        ->assertSee('EST-TRIA-A')
        ->assertSee('EST-TRIB-B');

    $rowsT1 = $component->instance()->getDetectStudentsProperty();
    expect($rowsT1)->toHaveCount(2);

    $component->call('resetFilters')
        ->assertSet('searched', false)
        ->call('buscar')
        ->assertHasNoErrors('buscar')
        ->assertSet('searched', true);
});
