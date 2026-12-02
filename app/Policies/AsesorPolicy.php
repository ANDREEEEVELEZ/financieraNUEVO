<?php

namespace App\Policies;

use App\Models\Asesor;
use App\Models\User;

/**
 * Portfolio rules for asesores.
 *
 * Advisors never manage the asesor catalog; only operations and credit
 * supervisors can. Unknown roles fail closed.
 */
class AsesorPolicy
{
    private const ADMIN_ROLES = ['super_admin', 'Jefe de operaciones', 'Jefe de creditos'];

    private const MANAGER_ROLES = ['super_admin', 'Jefe de operaciones'];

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
        return $user->active && $user->hasAnyRole(self::MANAGER_ROLES);
    }

    public function update(User $user, Asesor $asesor): bool
    {
        return $user->active && $user->hasAnyRole(self::MANAGER_ROLES);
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
