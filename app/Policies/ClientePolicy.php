<?php

namespace App\Policies;

use App\Models\Cliente;
use App\Models\User;

/**
 * Portfolio rules for clientes.
 *
 * An advisor only reaches the clients assigned to their own asesor profile.
 * Operations and credit supervisors see the whole cartera; unknown roles fail
 * closed. Deletion is never physical: retirement happens through update().
 */
class ClientePolicy
{
    private const ADMIN_ROLES = ['super_admin', 'Jefe de operaciones', 'Jefe de creditos'];

    private const CREATE_ROLES = ['super_admin', 'Jefe de operaciones'];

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

    public function view(User $user, Cliente $cliente): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->hasAnyRole(self::ADMIN_ROLES)) {
            return true;
        }

        return $user->asesor !== null && $cliente->asesor_id === $user->asesor->id;
    }

    public function create(User $user): bool
    {
        if (! $user->active) {
            return false;
        }

        if ($user->hasAnyRole(self::CREATE_ROLES)) {
            return true;
        }

        return $user->hasRole('Asesor') && $user->asesor !== null;
    }

    public function update(User $user, Cliente $cliente): bool
    {
        return $this->view($user, $cliente);
    }

    public function delete(User $user, Cliente $cliente): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Cliente $cliente): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Cliente $cliente): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Cliente $cliente): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
