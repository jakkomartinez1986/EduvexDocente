<?php

use App\Models\Identity\Users\Teacher;
use App\Models\Security\Authorizations\Role;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    foreach (['ADMIN', 'SUPER-ADMIN', 'DOCENTE'] as $name) {
        Role::firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['description' => $name]
        );
    }
});

it('allows administrators to logically remove teacher accounts and preserve their history', function (string $actorRole): void {
    $actor = User::factory()->create();
    $actor->assignRole($actorRole);
    $actor->forceFill(['email_verified_at' => now()])->save();

    $teacher = Teacher::factory()->create();
    $target = $teacher->user;
    $target->assignRole('ADMIN');
    $target->assignRole('DOCENTE');

    Livewire::actingAs($actor)
        ->test('pages::system.identity.users.index')
        ->assertSee('Eliminar usuario')
        ->call('executeArchiveUser', ['id' => $target->id])
        ->assertDontSee($target->email);

    $archivedUser = $target->fresh();
    $archivedTeacher = Teacher::withTrashed()->findOrFail($teacher->id);

    $this->assertModelExists($archivedUser);
    expect($archivedUser->status)->toBe(0)
        ->and($archivedUser->archived_at)->not->toBeNull()
        ->and($archivedUser->hasRole('ADMIN'))->toBeTrue()
        ->and($archivedUser->hasRole('DOCENTE'))->toBeFalse()
        ->and($archivedTeacher->trashed())->toBeTrue();

    $this->actingAs($actor)
        ->get(route('system.identity.users.edit', $archivedUser->id))
        ->assertNotFound();

    $this->actingAs($actor)
        ->get(route('system.identity.users.show', $archivedUser->id))
        ->assertNotFound();
})->with([
    'admin' => 'ADMIN',
    'super admin' => 'SUPER-ADMIN',
]);

it('does not allow deleting a super admin account', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('ADMIN');

    $teacher = Teacher::factory()->create();
    $target = $teacher->user;
    $target->assignRole('SUPER-ADMIN');
    $target->assignRole('DOCENTE');

    Livewire::actingAs($actor)
        ->test('pages::system.identity.users.index')
        ->call('executeArchiveUser', ['id' => $target->id]);

    expect($target->fresh()->archived_at)->toBeNull()
        ->and($target->fresh()->isActive())->toBeTrue()
        ->and(Teacher::find($teacher->id))->not->toBeNull();
});

it('does not allow deleting users without an active teacher profile', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('ADMIN');

    $target = User::factory()->create(['status' => 1]);
    $target->assignRole('ADMIN');

    Livewire::actingAs($actor)
        ->test('pages::system.identity.users.index')
        ->call('executeArchiveUser', ['id' => $target->id]);

    expect($target->fresh()->archived_at)->toBeNull()
        ->and($target->fresh()->isActive())->toBeTrue();
});

it('does not allow users without management roles to archive teacher accounts', function (): void {
    $actor = User::factory()->create();
    $teacher = Teacher::factory()->create();
    $target = $teacher->user;

    Livewire::actingAs($actor)
        ->test('pages::system.identity.users.index')
        ->call('executeArchiveUser', ['id' => $target->id]);

    expect($target->fresh()->archived_at)->toBeNull()
        ->and($target->fresh()->isActive())->toBeTrue()
        ->and(Teacher::find($teacher->id))->not->toBeNull();
});
