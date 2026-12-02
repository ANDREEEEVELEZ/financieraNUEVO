<?php

namespace App\Policies;

use App\Models\MovimientoFinanciero;
use App\Models\User;

class MovimientoFinancieroPolicy
{
    private const VIEW_ROLES = ['super_admin', 'Jefe de operaciones', 'Jefe de creditos'];

    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess() && $user->hasAnyRole(self::VIEW_ROLES);
    }

    public function view(User $user, MovimientoFinanciero $movimiento): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, MovimientoFinanciero $movimiento): bool
    {
        return false;
    }

    public function delete(User $user, MovimientoFinanciero $movimiento): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
