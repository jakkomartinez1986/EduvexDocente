<?php

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Models\Identity\Intake\StudentIntakeSubmission;
use App\Models\Identity\Users\Teacher;
use App\Models\Setting\EducationalSettings\Area;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Nivel;
use App\Models\Setting\EducationalSettings\Shift;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Models\User;
use App\Services\Identity\StudentIntakeService;
use App\Services\NavigationService;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function intakeContext(): array
{
    $year = ScolarYear::factory()->active()->create();
    $shift = Shift::factory()->create();
    $nivel = Nivel::factory()->create(['shift_id' => $shift->id]);
    $grade = Grade::factory()->create(['nivel_id' => $nivel->id]);
    $area = Area::factory()->create();
    $subject = Subject::factory()->create(['area_id' => $area->id]);
    $teacher = Teacher::factory()->create();
    Role::query()->firstOrCreate(['name' => 'DOCENTE', 'guard_name' => 'web'], ['description' => 'Docente']);
    $teacher->user->assignRole('DOCENTE');
    $trimester = AcademicPeriod::factory()->create(['year_id' => $year->id]);
    ClassSchedule::factory()->create([
        'year_id' => $year->id,
        'teacher_id' => $teacher->id,
        'subject_id' => $subject->id,
        'grade_id' => $grade->id,
    ]);

    return compact('year', 'grade', 'subject', 'teacher', 'trimester');
}

it('allows admin to generate, revoke and reactivate intake links', function (): void {
    $ctx = intakeContext();
    Role::query()->firstOrCreate(['name' => 'ADMIN', 'guard_name' => 'web'], ['description' => 'Admin']);
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');
    $generatedUrl = '';

    $component = Livewire::actingAs($admin)
        ->test('pages::system.identity.intake.index')
        ->set('gradeId', $ctx['grade']->id)
        ->set('linkType', 'student')
        ->call('generateLink')
        ->assertSet('generatedUrl', function ($value) use (&$generatedUrl): bool {
            $generatedUrl = $value;

            return is_string($value) && str_contains($value, '/intake/student/');
        })
        ->assertSee('<svg', false);

    $component->assertSeeHtml('>'.$generatedUrl.'</textarea>');

    expect(StudentIntakeLink::query()->where('grade_id', $ctx['grade']->id)->where('year_id', $ctx['year']->id)->count())->toBe(1);

    $link = StudentIntakeLink::query()->latest('id')->firstOrFail();
    $component->call('revokeLink', $link->id);

    expect($link->fresh()->is_revoked)->toBeTrue()
        ->and($link->fresh()->canBeReactivated())->toBeTrue();

    $component->call('activateLink', $link->id);

    expect($link->fresh()->is_revoked)->toBeFalse();
});

it('renders the representative form with a larger layout and relationship choices', function (): void {
    $ctx = intakeContext();
    ['token' => $token] = app(StudentIntakeService::class)->createLink(
        $ctx['grade']->id,
        $ctx['year']->id,
        'representative',
        $ctx['teacher']->user->id,
    );

    Livewire::test('pages::public.intake.representative', ['token' => $token])
        ->assertSeeHtml('max-w-6xl')
        ->assertSeeHtml('<option value="Madre">Madre</option>')
        ->assertSeeHtml('<option value="Padre">Padre</option>')
        ->assertSee('Correo')
        ->assertDontSee('Correo (opcional)')
        ->assertDontSee('Fecha de nacimiento del estudiante');
});

it('allows teacher with schedule context to generate intake links', function (): void {
    $ctx = intakeContext();
    $generatedUrl = '';

    Livewire::actingAs($ctx['teacher']->user)
        ->test('pages::system.identity.intake.index')
        ->set('gradeId', $ctx['grade']->id)
        ->set('linkType', 'student')
        ->call('generateLink')
        ->assertSet('generatedUrl', function ($value) use (&$generatedUrl): bool {
            $generatedUrl = $value;

            return is_string($value) && str_contains($value, '/intake/student/');
        })
        ->assertSeeHtml('>'.$generatedUrl.'</textarea>');

    expect(StudentIntakeLink::query()->where('created_by', $ctx['teacher']->user->id)->count())->toBe(1);
});

it('offers a teacher only the unique courses from active schedules', function (): void {
    $ctx = intakeContext();
    $otherGrade = Grade::factory()->create([
        'nivel_id' => $ctx['grade']->nivel_id,
        'grade_name' => '1° BT Informática',
        'section' => 'B',
    ]);

    ClassSchedule::factory()->count(2)->create([
        'year_id' => $ctx['year']->id,
        'teacher_id' => $ctx['teacher']->id,
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $otherGrade->id,
        'is_active' => true,
    ]);

    $inactiveGrade = Grade::factory()->create([
        'nivel_id' => $ctx['grade']->nivel_id,
        'grade_name' => '3° BT Informática',
        'section' => 'C',
    ]);
    ClassSchedule::factory()->create([
        'year_id' => $ctx['year']->id,
        'teacher_id' => $ctx['teacher']->id,
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $inactiveGrade->id,
        'is_active' => false,
    ]);

    Livewire::actingAs($ctx['teacher']->user)
        ->test('pages::system.identity.intake.index')
        ->assertSet('grades', function (array $grades) use ($ctx, $otherGrade): bool {
            $ids = collect($grades)->pluck('id');

            return $ids->contains($ctx['grade']->id)
                && $ids->contains($otherGrade->id)
                && $ids->count() === 2;
        })
        ->assertSet('grades', function (array $grades) use ($ctx): bool {
            $labels = collect($grades)->pluck('name')->implode(' ');

            return ! str_contains($labels, $ctx['subject']->subject_name);
        });
});

it('limits a tutor to the course they tutor and rejects other courses', function (): void {
    $ctx = intakeContext();
    $tutorSubject = Subject::factory()->create([
        'area_id' => $ctx['subject']->area_id,
        'subject_name' => 'Acompañamiento integral en el aula',
    ]);
    $tutorGrade = Grade::factory()->create([
        'nivel_id' => $ctx['grade']->nivel_id,
        'grade_name' => '2° BT Técnico Desarrollo Software',
        'section' => 'A',
    ]);

    ClassSchedule::factory()->create([
        'year_id' => $ctx['year']->id,
        'teacher_id' => $ctx['teacher']->id,
        'subject_id' => $tutorSubject->id,
        'grade_id' => $tutorGrade->id,
        'is_active' => true,
    ]);
    Role::query()->firstOrCreate(['name' => 'TUTOR', 'guard_name' => 'web'], ['description' => 'Tutor']);
    Role::query()->firstOrCreate(['name' => 'DOCENTE', 'guard_name' => 'web'], ['description' => 'Docente']);
    $ctx['teacher']->user->assignRole(['TUTOR', 'DOCENTE']);

    $this->actingAs($ctx['teacher']->user);
    $menuGroups = app(NavigationService::class)->filteredGroups();
    $teacherMenuLink = collect($menuGroups['Docente']['links'])
        ->firstWhere('name', 'Formulario de registro (docente)');
    $tutorMenuLink = collect($menuGroups['Tutor']['links'])
        ->firstWhere('name', 'Formulario de registro (docente)');

    expect(parse_url($teacherMenuLink['route'], PHP_URL_QUERY))->toBe('context=teacher')
        ->and(parse_url($tutorMenuLink['route'], PHP_URL_QUERY))->toBe('context=tutor');

    Livewire::withQueryParams(['context' => 'tutor'])
        ->actingAs($ctx['teacher']->user)
        ->test('pages::system.identity.intake.index')
        ->assertSet('grades', fn (array $grades): bool => count($grades) === 1
            && $grades[0]['id'] === $tutorGrade->id
            && str_contains($grades[0]['name'], '2° BT Técnico Desarrollo Software')
            && str_contains($grades[0]['name'], $ctx['grade']->nivel->shift->shift_name))
        ->set('gradeId', $ctx['grade']->id)
        ->call('generateLink')
        ->assertForbidden();

    expect(StudentIntakeLink::query()->where('created_by', $ctx['teacher']->user->id)->exists())->toBeFalse();

    Livewire::withQueryParams(['context' => 'teacher'])
        ->actingAs($ctx['teacher']->user)
        ->test('pages::system.identity.intake.index')
        ->assertSet('grades', function (array $grades) use ($ctx, $tutorGrade): bool {
            $ids = collect($grades)->pluck('id');

            return $ids->contains($ctx['grade']->id)
                && $ids->contains($tutorGrade->id)
                && $ids->count() === 2;
        });
});

it('forbids docente and tutor roles from generating a teacher intake link', function (): void {
    $ctx = intakeContext();

    Livewire::actingAs($ctx['teacher']->user)
        ->test('pages::system.identity.intake.index')
        ->set('gradeId', $ctx['grade']->id)
        ->set('linkType', 'teacher')
        ->call('generateLink')
        ->assertForbidden();

    expect(StudentIntakeLink::query()->where('type', 'teacher')->exists())->toBeFalse();
});

it('allows admin to generate a teacher intake link', function (): void {
    $ctx = intakeContext();
    Role::query()->firstOrCreate(['name' => 'ADMIN', 'guard_name' => 'web'], ['description' => 'Admin']);
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');

    Livewire::actingAs($admin)
        ->test('pages::system.identity.intake.index')
        ->set('gradeId', $ctx['grade']->id)
        ->set('linkType', 'teacher')
        ->call('generateLink')
        ->assertSet('generatedUrl', fn ($value): bool => is_string($value) && str_contains($value, '/intake/teacher/'));

    expect(StudentIntakeLink::query()->where('type', 'teacher')->count())->toBe(1);
});

it('lets admin and super-admin share links for inactive courses without activating them', function (string $role): void {
    $ctx = intakeContext();
    $inactiveGrade = Grade::factory()->create([
        'nivel_id' => $ctx['grade']->nivel_id,
        'status' => 0,
    ]);
    Role::query()->firstOrCreate(['name' => $role, 'guard_name' => 'web'], ['description' => $role]);
    $user = User::factory()->create();
    $user->assignRole($role);

    Livewire::actingAs($user)
        ->test('pages::system.identity.intake.index')
        ->assertSet('grades', fn (array $grades): bool => collect($grades)->pluck('id')->contains($inactiveGrade->id))
        ->set('gradeId', $inactiveGrade->id)
        ->set('linkType', 'teacher')
        ->call('generateLink')
        ->assertSet('generatedUrl', fn ($value): bool => is_string($value) && str_contains($value, '/intake/teacher/'));

    expect($inactiveGrade->fresh()->status)->toBe(0)
        ->and(StudentIntakeLink::query()->where('grade_id', $inactiveGrade->id)->where('type', 'teacher')->count())->toBe(1);
})->with(['ADMIN', 'SUPER-ADMIN']);

it('publishes the registration form in the admin menu', function (): void {
    Role::query()->firstOrCreate(['name' => 'ADMIN', 'guard_name' => 'web'], ['description' => 'Admin']);
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');

    $this->actingAs($admin);

    $links = collect(app(NavigationService::class)->filteredGroups())
        ->flatMap(fn (array $group): array => $group['links']);

    expect($links->pluck('label'))->toContain('Compartir formulario de registro');
});

it('allows admin to approve a pending intake submission', function (): void {
    $ctx = intakeContext();
    Role::query()->firstOrCreate(['name' => 'ADMIN', 'guard_name' => 'web'], ['description' => 'Admin']);
    Role::query()->firstOrCreate(['name' => 'ESTUDIANTE', 'guard_name' => 'web'], ['description' => 'Estudiante']);
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');

    $plain = Str::random(40);
    $link = StudentIntakeLink::factory()->create([
        'type' => 'student',
        'token_hash' => hash('sha256', $plain),
        'grade_id' => $ctx['grade']->id,
        'year_id' => $ctx['year']->id,
    ]);

    $submission = StudentIntakeSubmission::factory()->create([
        'student_intake_link_id' => $link->id,
        'grade_id' => $ctx['grade']->id,
        'year_id' => $ctx['year']->id,
        'action' => 'create',
        'type' => 'student',
        'status' => 'pending',
        'student_dni' => '1710034065',
        'student_birth_date' => '2012-01-01',
        'payload' => [
            'name' => 'Nuevo',
            'lastname' => 'Estudiante',
            'dni' => '1710034065',
            'email' => 'nuevo.estudiante@example.com',
            'phone' => '022345678',
            'cellphone' => '0991234567',
            'address' => 'Quito',
            'birth_date' => '2012-01-01',
            'blood_type' => '',
            'emergency_contact' => '',
            'medical_info' => '',
        ],
    ]);

    Livewire::actingAs($admin)
        ->test('pages::system.identity.intake.index')
        ->set('statusFilter', 'pending')
        ->call('approve', $submission->id)
        ->assertHasNoErrors();

    $submission->refresh();
    expect($submission->status)->toBe('approved')
        ->and($submission->matched_student_id)->not->toBeNull();
});
