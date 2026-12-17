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
    $trimester = AcademicPeriod::factory()->create(['year_id' => $year->id]);
    ClassSchedule::factory()->create([
        'year_id' => $year->id,
        'teacher_id' => $teacher->id,
        'subject_id' => $subject->id,
        'grade_id' => $grade->id,
    ]);

    return compact('year', 'grade', 'subject', 'teacher', 'trimester');
}

it('allows teacher with schedule context to generate intake link', function (): void {
    $ctx = intakeContext();

    $component = Livewire::actingAs($ctx['teacher']->user)
        ->test('pages::system.identity.intake.index')
        ->set('gradeId', $ctx['grade']->id)
        ->set('linkType', 'student')
        ->call('generateLink')
        ->assertSet('generatedUrl', fn ($v) => is_string($v) && str_contains($v, '/intake/student/'))
        ->assertSee('<svg', false);

    expect(StudentIntakeLink::query()->where('grade_id', $ctx['grade']->id)->where('year_id', $ctx['year']->id)->count())->toBe(1);

    $link = StudentIntakeLink::query()->latest('id')->firstOrFail();
    $component->call('revokeLink', $link->id);

    expect($link->fresh()->is_revoked)->toBeTrue()
        ->and($link->fresh()->canBeReactivated())->toBeTrue();

    $component->call('activateLink', $link->id);

    expect($link->fresh()->is_revoked)->toBeFalse();
});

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
