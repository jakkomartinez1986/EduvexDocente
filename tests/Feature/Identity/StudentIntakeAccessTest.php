<?php

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Models\User;
use Illuminate\Support\Str;

it('shows invalid message for expired student intake link', function (): void {
    $plain = Str::random(40);
    StudentIntakeLink::factory()->expired()->create([
        'type' => 'student',
        'token_hash' => hash('sha256', $plain),
    ]);

    $this->get(route('public.intake.student', ['token' => $plain]))
        ->assertOk()
        ->assertSee('no es válido');
});

it('shows invalid message for revoked representative intake link', function (): void {
    $plain = Str::random(40);
    StudentIntakeLink::factory()->revoked()->create([
        'type' => 'representative',
        'token_hash' => hash('sha256', $plain),
    ]);

    $this->get(route('public.intake.representative', ['token' => $plain]))
        ->assertOk()
        ->assertSee('no es válido');
});

it('blocks intake review page for users without allowed role', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('system.identity.intake.index'))
        ->assertForbidden();
});
