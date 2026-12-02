<?php

namespace App\Policies;

use App\Models\TramoCredito;
use App\Models\User;

/**
 * Only super_admin administers the tramo catalog (dominio crédito §7).
 * Tramos are retired through estado, never physically deleted.
 */
class TramoCreditoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->active && $user->hasRole('super_admin');
    }

    public function view(User $user, TramoCredito $tramo): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, TramoCredito $tramo): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, TramoCredito $tramo): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, TramoCredito $tramo): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, TramoCredito $tramo): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, TramoCredito $tramo): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
