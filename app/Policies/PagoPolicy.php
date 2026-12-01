<?php

namespace App\Policies;

use App\Models\Pago;
use App\Models\Prestamo;
use App\Models\User;

class PagoPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->create($user);
    }

    public function create(User $user): bool
    {
        return $user->hasActiveAccess() && $user->hasAnyRole(['super_admin', 'Asesor', 'Jefe de operaciones', 'Jefe de creditos']);
    }

    public function view(User $user, Pago $pago): bool
    {
        if (! $this->create($user)) {
            return false;
        }

        return Prestamo::query()
            ->visiblePorUsuario($user)
            ->whereKey($pago->prestamo_id)
            ->exists();
    }

    public function reverse(User $user, Pago $pago): bool
    {
        return $user->active && $user->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos']);
    }

    public function update(User $user, Pago $pago): bool
    {
        return false;
    }

    public function delete(User $user, Pago $pago): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
