<?php

namespace App\Models;

use App\Enums\EstadoRegistro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Cliente extends DomainModel
{
    protected $table = 'clientes';

    protected $fillable = [
        'persona_id',
        'asesor_id',
        'infocorp',
        'ciclo',
        'condicion_vivienda',
        'actividad',
        'condicion_personal',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'persona_id' => 'integer',
            'asesor_id' => 'integer',
            'estado' => EstadoRegistro::class,
        ];
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    public function asesor(): BelongsTo
    {
        return $this->belongsTo(Asesor::class, 'asesor_id');
    }

    /**
     * Every membership row, including former groups.
     */
    public function grupos(): BelongsToMany
    {
        return $this->belongsToMany(Grupo::class, 'grupo_cliente', 'cliente_id', 'grupo_id')
            ->withPivot(['rol', 'fecha_ingreso', 'fecha_salida', 'estado'])
            ->withTimestamps();
    }

    public function gruposActuales(): BelongsToMany
    {
        return $this->grupos()->wherePivotNull('fecha_salida');
    }

    public function gruposAnteriores(): BelongsToMany
    {
        return $this->grupos()->wherePivotNotNull('fecha_salida');
    }

    public function tieneGrupoActivo(): bool
    {
        return $this->gruposActuales()
            ->where('grupos.estado', EstadoRegistro::Activo->value)
            ->exists();
    }

    public function getGrupoActivoAttribute(): ?Grupo
    {
        return $this->gruposActuales()
            ->where('grupos.estado', EstadoRegistro::Activo->value)
            ->first();
    }

    /**
     * Scope the cartera for the authenticated user. Unknown roles fail closed.
     */
    public function scopeVisiblePorUsuario(Builder $query, User $user): Builder
    {
        if ($user->hasRole('Asesor')) {
            $asesorId = Asesor::query()->where('user_id', $user->id)->value('id');

            return $asesorId
                ? $query->where('clientes.asesor_id', $asesorId)
                : $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }
}
