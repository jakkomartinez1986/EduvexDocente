<?php

use App\Models\Identity\Users\Representative;
use App\Models\Identity\Users\Student;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Cache::flush();
});

function seedRepresentativesColumnContext(): array
{
    $context = academicContext();

    $withRepresentatives = Student::factory()->create();
    $withoutRepresentatives = Student::factory()->create();

    foreach ([$withRepresentatives, $withoutRepresentatives] as $student) {
        StudentEnrollment::factory()->create([
            'student_id' => $student->id,
            'grade_id' => $context['grade']->id,
            'year_id' => $context['year']->id,
            'academic_year' => $context['year']->year_name,
        ]);
    }

    $firstRepresentative = User::factory()->create([
        'name' => 'ANA MARIA',
        'lastname' => 'PEREZ GOMEZ',
        'cellphone' => '0991234567',
    ]);
    $secondRepresentative = User::factory()->create([
        'name' => 'LUIS',
        'lastname' => 'TORRES',
        'cellphone' => '0987654321',
    ]);

    foreach ([$firstRepresentative, $secondRepresentative] as $representativeUser) {
        Representative::factory()->create([
            'user_id' => $representativeUser->id,
            'student_id' => $withRepresentatives->id,
        ]);
    }

    return [...$context, 'withRepresentatives' => $withRepresentatives];
}

function assignRepresentativesColumnRole(User $user, string $roleName): void
{
    $user->assignRole(Role::firstOrCreate([
        'name' => $roleName,
        'guard_name' => 'web',
    ], [
        'description' => $roleName,
    ]));
}

test('el listado del docente muestra los representantes y avisa cuando no hay uno registrado', function (): void {
    $context = seedRepresentativesColumnContext();
    assignRepresentativesColumnRole($context['teacher']->user, 'DOCENTE');

    $this->actingAs($context['teacher']->user);

    Livewire::test('pages::system.identity.students.index')
        ->assertSuccessful()
        ->assertSee('Representantes')
        ->assertSee('PEREZ GOMEZ ANA MARIA')
        ->assertSee('0991234567')
        ->assertSee('TORRES LUIS')
        ->assertSee('0987654321')
        ->assertSee('text-[11px]', escape: false)
        ->assertSee('rep / no registrado')
        ->assertSee('bg-red-50', escape: false);
});

test('el listado del tutor muestra los representantes y avisa cuando no hay uno registrado', function (): void {
    $context = seedRepresentativesColumnContext();
    assignRepresentativesColumnRole($context['teacher']->user, 'TUTOR');

    $tutorSubject = Subject::factory()->create([
        'subject_name' => 'Acompañamiento integral en el aula',
    ]);
    ClassSchedule::factory()->create([
        'year_id' => $context['year']->id,
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $tutorSubject->id,
        'grade_id' => $context['grade']->id,
    ]);

    $this->actingAs($context['teacher']->user);

    Livewire::test('pages::system.teachers-management.tutors.students.index')
        ->assertSuccessful()
        ->assertSee('Representantes')
        ->assertSee('PEREZ GOMEZ ANA MARIA')
        ->assertSee('0991234567')
        ->assertSee('TORRES LUIS')
        ->assertSee('0987654321')
        ->assertSee('text-[11px]', escape: false)
        ->assertSee('rep / no registrado')
        ->assertSee('bg-red-50', escape: false);
});
