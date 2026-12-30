<?php

use App\Models\Identity\Users\Student;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Models\TeacherManagement\Attendances\Attendance;
use App\Models\TeacherManagement\Attendances\ClassObservation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('el dashboard carga con observaciones recientes pero sin notificaciones ni incidencias', function (): void {
    Cache::flush();

    $context = academicContext();

    $tutorSubject = Subject::factory()->create(['subject_name' => 'Acompañamiento integral en el aula']);
    ClassSchedule::factory()->create([
        'year_id' => $context['year']->id,
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $tutorSubject->id,
        'grade_id' => $context['grade']->id,
        'day' => 'MARTES',
        'start_time' => '07:00',
        'end_time' => '08:00',
    ]);

    ClassObservation::factory()->create([
        'class_schedule_id' => $context['schedule']->id,
        'teacher_id' => $context['teacher']->id,
        'tutor_id' => $context['teacher']->id,
        'year_id' => $context['year']->id,
        'observation_date' => now()->toDateString(),
    ]);

    $this->actingAs($context['teacher']->user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Actividad reciente');
});

test('el panel muestra la fecha de hoy sin imprimir la zona horaria', function (): void {
    Cache::flush();

    $context = academicContext();
    $expected = now()->locale(config('app.locale'))->translatedFormat('l, d \d\e F Y');

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::dashboard.index')
        ->assertOk()
        ->assertSet('todayLabel', $expected)
        ->assertSee($expected)
        ->assertDontSee('America/');
});

test('el panel y Mis Estudiantes cuentan los mismos estudiantes matriculados en horarios activos', function (): void {
    Cache::flush();

    $context = academicContext();
    $user = $context['teacher']->user;
    $user->assignRole(Role::firstOrCreate([
        'name' => 'DOCENTE',
        'guard_name' => 'web',
    ], [
        'description' => 'DOCENTE',
    ]));

    $activeGradeB = Grade::factory()->create(['nivel_id' => $context['nivel']->id]);
    ClassSchedule::factory()->create([
        'year_id' => $context['year']->id,
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $activeGradeB->id,
        'day' => 'MARTES',
        'start_time' => '08:00',
        'end_time' => '09:00',
        'is_active' => true,
    ]);

    $inactiveGrade = Grade::factory()->create(['nivel_id' => $context['nivel']->id]);
    ClassSchedule::factory()->create([
        'year_id' => $context['year']->id,
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $inactiveGrade->id,
        'day' => 'MIERCOLES',
        'start_time' => '09:00',
        'end_time' => '10:00',
        'is_active' => false,
    ]);

    $enrolled = collect();
    foreach ([$context['grade']->id, $context['grade']->id, $context['grade']->id, $activeGradeB->id, $activeGradeB->id] as $gradeId) {
        $student = Student::factory()->create();
        StudentEnrollment::factory()->create([
            'student_id' => $student->id,
            'grade_id' => $gradeId,
            'year_id' => $context['year']->id,
            'status' => 'active',
            'academic_year' => $context['year']->year_name,
        ]);
        $enrolled->push($student);
    }

    $inactiveGradeStudent = Student::factory()->create();
    StudentEnrollment::factory()->create([
        'student_id' => $inactiveGradeStudent->id,
        'grade_id' => $inactiveGrade->id,
        'year_id' => $context['year']->id,
        'status' => 'active',
        'academic_year' => $context['year']->year_name,
    ]);

    $withdrawnStudent = Student::factory()->create();
    StudentEnrollment::factory()->create([
        'student_id' => $withdrawnStudent->id,
        'grade_id' => $context['grade']->id,
        'year_id' => $context['year']->id,
        'status' => 'withdrawn',
        'academic_year' => $context['year']->year_name,
    ]);

    foreach ([$inactiveGradeStudent, $withdrawnStudent] as $student) {
        Attendance::create([
            'class_schedule_id' => $context['schedule']->id,
            'year_id' => $context['year']->id,
            'teacher_id' => $context['teacher']->id,
            'student_id' => $student->id,
            'recorded_by' => $user->id,
            'date' => now()->toDateString(),
            'status' => 'A',
        ]);
    }

    $user->refresh();

    $list = Livewire::actingAs($user)->test('pages::system.identity.students.index')->assertOk();
    expect($list->get('records')->total())->toBe(5);

    foreach ($enrolled as $student) {
        $list->assertSee($student->student_code);
    }
    $list->assertDontSee($inactiveGradeStudent->student_code)
        ->assertDontSee($withdrawnStudent->student_code);

    Livewire::actingAs($user)->test('pages::dashboard.index')
        ->assertOk()
        ->assertSet('stat2', 5)
        ->assertSet('stat2Label', 'Estudiantes');
});
