<?php

namespace App\Policies;

use App\Models\Prestamo;
use App\Models\User;

/**
 * Portfolio rules for loans.
 *
 * Supervisors see the whole portfolio; an advisor sees loans their direct
 * assignment owns and, only when a loan has no direct advisor, loans of a
 * group assigned to that profile. Everything resolves through
 * Prestamo::visiblePorUsuario() so resources, policies and reports cannot
 * drift apart. Unknown roles fail closed.
 *
 * There is no approved loan approval/disbursement workflow service yet, so
 * create, update and delete are denied until that service exists. This keeps
 * the read-only UI from writing a loan through Eloquent.
 */
class PrestamoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Prestamo $prestamo): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return Prestamo::query()
            ->visiblePorUsuario($user)
            ->whereKey($prestamo->getKey())
            ->exists();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Prestamo $prestamo): bool
    {
        return false;
    }

    public function delete(User $user, Prestamo $prestamo): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Prestamo $prestamo): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Prestamo $prestamo): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Prestamo $prestamo): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
