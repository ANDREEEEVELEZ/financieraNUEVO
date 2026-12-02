<?php

namespace App\Policies;

use App\Models\Grupo;
use App\Models\User;

/**
 * Portfolio rules for grupos.
 *
 * An advisor only reaches the groups assigned to their own asesor profile.
 * Operations and credit supervisors see the whole cartera; unknown roles fail
 * closed. Deletion is never physical: retirement happens through update().
 */
class GrupoPolicy
{
    private const ADMIN_ROLES = ['super_admin', 'Jefe de operaciones', 'Jefe de creditos'];

    private const WRITE_ROLES = ['super_admin', 'Jefe de creditos'];

    public function viewAny(User $user): bool
    {
        if (! $user->active) {
            return false;
        }

        if ($user->hasAnyRole(self::ADMIN_ROLES)) {
            return true;
        }

        return $user->hasRole('Asesor') && $user->asesor !== null;
    }

    public function view(User $user, Grupo $grupo): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->hasAnyRole(self::ADMIN_ROLES)) {
            return true;
        }

        return $user->asesor !== null && $grupo->asesor_id === $user->asesor->id;
    }

    /**
     * Writing a group belongs to super_admin, Jefe de creditos and an advisor
     * with a profile. Jefe de operaciones stays read-only (dominio grupo §5).
     */
    public function create(User $user): bool
    {
        if (! $user->active) {
            return false;
        }

        if ($user->hasAnyRole(self::WRITE_ROLES)) {
            return true;
        }

        return $user->hasRole('Asesor') && $user->asesor !== null;
    }

    public function update(User $user, Grupo $grupo): bool
    {
        if (! $this->create($user)) {
            return false;
        }

        if ($user->hasAnyRole(self::WRITE_ROLES)) {
            return true;
        }

        return $user->asesor !== null && $grupo->asesor_id === $user->asesor->id;
    }

    public function delete(User $user, Grupo $grupo): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Grupo $grupo): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Grupo $grupo): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Grupo $grupo): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
