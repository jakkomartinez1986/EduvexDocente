<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\Identity\Users\Teacher;
use App\Models\Security\Authorizations\Role;
use App\Models\User;
use App\Services\Identity\SuperAdminService;
use App\Services\Identity\TeacherProfileService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class ArchiveTeacherUserAction
{
    public function handle(User $target, User $actor): void
    {
        if (! $actor->hasAnyRole(['ADMIN', SuperAdminService::ROLE_NAME])) {
            throw new AuthorizationException('No tienes permisos para eliminar usuarios.');
        }

        if ($actor->is($target)) {
            throw new DomainException('No puedes eliminar tu propia cuenta.');
        }

        DB::transaction(function () use ($actor, $target): void {
            $currentActor = User::query()
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->find($actor->id);

            if (! $currentActor || ! $currentActor->hasAnyRole(['ADMIN', SuperAdminService::ROLE_NAME])) {
                throw new AuthorizationException('No tienes permisos para eliminar usuarios.');
            }

            $user = User::query()
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->find($target->id);

            if (! $user) {
                throw new DomainException('La cuenta ya fue eliminada o no está disponible.');
            }

            if ($currentActor->is($user)) {
                throw new DomainException('No puedes eliminar tu propia cuenta.');
            }

            if ($user->roles()->where('name', SuperAdminService::ROLE_NAME)->exists()) {
                throw new DomainException('La cuenta SUPER-ADMIN está protegida y no se puede eliminar.');
            }

            $teacher = Teacher::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $teacher) {
                throw new DomainException('Solo se pueden eliminar cuentas con un perfil docente activo.');
            }

            $teacher->delete();

            $teacherRole = Role::query()
                ->where('name', TeacherProfileService::ROLE_NAME)
                ->where('guard_name', 'web')
                ->first();

            if ($teacherRole) {
                $user->removeRole($teacherRole);
            }

            $user->status = 0;
            $user->archived_at = now();
            $user->save();
        });
    }
}
