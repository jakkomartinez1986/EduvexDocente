<?php

use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use App\Services\Identity\StudentIntakeService;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Role::firstOrCreate(['name' => 'ESTUDIANTE', 'guard_name' => 'web'], ['description' => 'Estudiante']);
    Role::firstOrCreate(['name' => 'REPRESENTANTE', 'guard_name' => 'web'], ['description' => 'Representante']);
    Role::firstOrCreate(['name' => 'ADMIN', 'guard_name' => 'web'], ['description' => 'Admin']);
});

it('shows public student intake form for active link and blocks revoked link', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $reviewer = User::factory()->create();
    $service = app(StudentIntakeService::class);

    ['token' => $token, 'link' => $link] = $service->createLink($grade->id, $year->id, 'student', $reviewer->id, now()->addDay());

    $this->get(route('public.intake.student', ['token' => $token]))
        ->assertOk()
        ->assertSee('Ficha del estudiante');

    $service->revokeLink($link);

    $this->get(route('public.intake.student', ['token' => $token]))
        ->assertOk()
        ->assertSee('Formulario no disponible');
});

it('shows the shared left panel image on authentication and intake pages', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $creator = User::factory()->create();
    $service = app(StudentIntakeService::class);
    ['token' => $studentToken] = $service->createLink($grade->id, $year->id, 'student', $creator->id);
    ['token' => $representativeToken] = $service->createLink($grade->id, $year->id, 'representative', $creator->id);
    $imageUrl = asset('app-resources/img/background/'.rawurlencode('EduvexDocente_ Innovación educativa digital.png'));

    $this->get(route('login'))
        ->assertOk()
        ->assertSee($imageUrl, false)
        ->assertSee('h-full w-full object-cover', false);
    $this->get(route('register'))->assertOk()->assertSee($imageUrl, false);
    $this->get(route('public.intake.student', ['token' => $studentToken]))
        ->assertOk()
        ->assertSee($imageUrl, false)
        ->assertSee('max-w-6xl', false);
    $this->get(route('public.intake.representative', ['token' => $representativeToken]))
        ->assertOk()
        ->assertSee($imageUrl, false)
        ->assertSee('max-w-6xl', false);
});

it('shows public teacher intake form for active link and blocks revoked link', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $creator = User::factory()->create();
    $service = app(StudentIntakeService::class);

    ['token' => $token, 'link' => $link] = $service->createLink($grade->id, $year->id, 'teacher', $creator->id, now()->addDay());

    $this->get(route('public.intake.teacher', ['token' => $token]))
        ->assertOk()
        ->assertSee('Ficha del docente')
        ->assertSee('Datos profesionales');

    $service->revokeLink($link);

    $this->get(route('public.intake.teacher', ['token' => $token]))
        ->assertOk()
        ->assertSee('Formulario no disponible');
});

it('protects intake review page by role', function (): void {
    Role::firstOrCreate(['name' => 'DOCENTE', 'guard_name' => 'web'], ['description' => 'Docente']);
    Role::firstOrCreate(['name' => 'TUTOR', 'guard_name' => 'web'], ['description' => 'Tutor']);
    Role::firstOrCreate(['name' => 'SUPER-ADMIN', 'guard_name' => 'web'], ['description' => 'Super Admin']);

    $user = User::factory()->create();
    $docente = User::factory()->create();
    $docente->assignRole('DOCENTE');
    $tutor = User::factory()->create();
    $tutor->assignRole('TUTOR');
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('SUPER-ADMIN');

    $this->actingAs($user)->get(route('system.identity.intake.index'))->assertForbidden();
    $this->actingAs($docente)->get(route('system.identity.intake.index'))->assertForbidden();
    $this->actingAs($tutor)->get(route('system.identity.intake.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('system.identity.intake.index'))->assertOk();
    $this->actingAs($superAdmin)->get(route('system.identity.intake.index'))->assertOk();
});
