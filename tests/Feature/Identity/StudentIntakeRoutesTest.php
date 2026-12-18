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

it('protects intake review page by role', function (): void {
    $user = User::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');

    $this->actingAs($user)->get(route('system.identity.intake.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('system.identity.intake.index'))->assertOk();
});
