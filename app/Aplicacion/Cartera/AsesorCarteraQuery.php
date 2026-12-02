<?php

namespace App\Aplicacion\Cartera;

use App\Models\Asesor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read model behind the advisor portfolio screen.
 *
 * Row-level scope lives in Asesor::visiblePorUsuario(), so the same query
 * fails closed for unknown roles and for advisors without an asesor row.
 * The aggregates are correlated subqueries: one statement, independent of
 * the number of advisors returned.
 */
class AsesorCarteraQuery
{
    public function for(User $user): Builder
    {
        return Asesor::query()
            ->visiblePorUsuario($user)
            ->withCount([
                'grupos',
                'membresias as integrantes_count' => fn (Builder $query): Builder => $query
                    ->whereNull('grupo_cliente.fecha_salida'),
            ]);
    }
}
