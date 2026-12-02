<?php

namespace App\Policies;

use App\Models\Asesor;
use App\Models\User;

/**
 * Portfolio rules for asesores.
 *
 * Only super_admin manages the asesor catalog (create, update, retire);
 * supervisors have read access and advisors see only their own row. Unknown
 * roles fail closed.
 */
class AsesorPolicy
{
    private const ADMIN_ROLES = ['super_admin', 'Jefe de operaciones', 'Jefe de creditos'];

    public function viewAny(User $user): bool
    {
        return $user->active && $user->hasAnyRole([...self::ADMIN_ROLES, 'Asesor']);
    }

    public function view(User $user, Asesor $asesor): bool
    {
        if (! $user->active) {
            return false;
        }

        if ($user->hasAnyRole(self::ADMIN_ROLES)) {
            return true;
        }

        return $user->hasRole('Asesor') && $asesor->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->active && $user->hasRole('super_admin');
    }

    public function update(User $user, Asesor $asesor): bool
    {
        return $user->active && $user->hasRole('super_admin');
    }

    public function delete(User $user, Asesor $asesor): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Asesor $asesor): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Asesor $asesor): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Asesor $asesor): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
