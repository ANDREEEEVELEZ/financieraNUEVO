<?php

namespace App\Models;

use App\Enums\EstadoRegistro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Asesor extends DomainModel
{
    protected $table = 'asesores';

    protected $fillable = [
        'persona_id',
        'user_id',
        'codigo_asesor',
        'fecha_ingreso',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'persona_id' => 'integer',
            'user_id' => 'integer',
            'fecha_ingreso' => 'date',
            'estado' => EstadoRegistro::class,
        ];
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    /**
     * Non-terminal loans owned by this advisor today (dominio §3). They must
     * be reassigned before the advisor can be retired (INV-CAR-9). Terminal
     * loans keep the advisor that closed them and never block.
     */
    public function prestamosNoTerminales(): HasMany
    {
        return $this->hasMany(Prestamo::class)
            ->whereIn('prestamos.estado', Grupo::ESTADOS_PRESTAMO_NO_TERMINALES);
    }

    /**
     * Memberships of the groups owned by this advisor.
     *
     * Used to derive the current member count without loading every row.
     */
    public function membresias(): HasManyThrough
    {
        return $this->hasManyThrough(GrupoCliente::class, Grupo::class, 'asesor_id', 'grupo_id');
    }

    /**
     * Scope the cartera for the authenticated user. Unknown roles fail closed.
     */
    public function scopeVisiblePorUsuario(Builder $query, User $user): Builder
    {
        if (! $user->hasActiveAccess()) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('Asesor')) {
            return $query->where('asesores.user_id', $user->id);
        }

        if ($user->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }
}
