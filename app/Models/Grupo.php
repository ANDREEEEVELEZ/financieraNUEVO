<?php

namespace App\Models;

use App\Enums\EstadoPrestamo;
use App\Enums\EstadoRegistro;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Grupo extends DomainModel
{
    /**
     * Non-terminal loan states (dominio §4 INV-GRU-4), derived from the
     * EstadoPrestamo enum so the list can never drift from it.
     *
     * @return list<string>
     */
    public static function estadosPrestamoNoTerminales(): array
    {
        return array_map(
            fn (EstadoPrestamo $estado): string => $estado->value,
            array_filter(EstadoPrestamo::cases(), fn (EstadoPrestamo $estado): bool => ! $estado->esTerminal()),
        );
    }

    protected $table = 'grupos';

    protected $fillable = [
        'asesor_id',
        'creado_por_id',
        'asesor_desde',
        'asesor_asignado_por_id',
        'nombre',
        'fecha_registro',
        'calificacion',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'asesor_id' => 'integer',
            'creado_por_id' => 'integer',
            'asesor_desde' => 'date',
            'asesor_asignado_por_id' => 'integer',
            'fecha_registro' => 'date',
            'estado' => EstadoRegistro::class,
        ];
    }

    /**
     * Current members: the membership has not been closed.
     */
    public function clientes(): BelongsToMany
    {
        return $this->belongsToMany(Cliente::class, 'grupo_cliente', 'grupo_id', 'cliente_id')
            ->withPivot(['rol', 'fecha_ingreso', 'fecha_salida', 'estado'])
            ->withTimestamps()
            ->whereNull('grupo_cliente.fecha_salida');
    }

    /**
     * Former members: the membership has a fecha_salida.
     */
    public function exIntegrantes(): BelongsToMany
    {
        return $this->belongsToMany(Cliente::class, 'grupo_cliente', 'grupo_id', 'cliente_id')
            ->withPivot(['rol', 'fecha_ingreso', 'fecha_salida', 'estado'])
            ->withTimestamps()
            ->whereNotNull('grupo_cliente.fecha_salida');
    }

    /**
     * Every membership row, current and former.
     */
    public function todosLosIntegrantes(): BelongsToMany
    {
        return $this->belongsToMany(Cliente::class, 'grupo_cliente', 'grupo_id', 'cliente_id')
            ->withPivot(['rol', 'fecha_ingreso', 'fecha_salida', 'estado'])
            ->withTimestamps();
    }

    public function prestamos(): HasMany
    {
        return $this->hasMany(Prestamo::class, 'grupo_id');
    }

    /**
     * Non-terminal loans of the group (dominio §4 INV-GRU-4). Exposed as a
     * relationship so list screens can withCount instead of querying per row.
     */
    public function prestamosNoTerminales(): HasMany
    {
        return $this->hasMany(Prestamo::class, 'grupo_id')
            ->whereIn('prestamos.estado', self::estadosPrestamoNoTerminales());
    }

    public function asesor(): BelongsTo
    {
        return $this->belongsTo(Asesor::class, 'asesor_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function asesorAsignadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asesor_asignado_por_id');
    }

    /**
     * A group with any non-terminal loan cannot change its membership.
     * Terminal loans (finalizado, rechazado, cancelado) do not block.
     */
    public function tienePrestamosNoTerminados(): bool
    {
        return $this->prestamosNoTerminales()->exists();
    }

    /**
     * Legacy name kept for existing callers; it means non-terminal loans.
     */
    public function tienePrestamosActivos(): bool
    {
        return $this->tienePrestamosNoTerminados();
    }

    public function getIntegrantesNombresAttribute(): string
    {
        // Loaded relation first (list screens eager-load it); one lazy load
        // otherwise. Never a fresh query when the relation is already loaded.
        return $this->clientes->loadMissing('persona')
            ->map(function (Cliente $cliente): string {
                return $cliente->persona
                    ? $cliente->persona->nombre.' '.$cliente->persona->apellidos
                    : 'Cliente #'.$cliente->id;
            })
            ->implode(', ');
    }

    public function getExIntegrantesNombresAttribute(): string
    {
        return $this->exIntegrantes->loadMissing('persona')
            ->map(function (Cliente $cliente): string {
                $fechaSalida = $cliente->pivot->fecha_salida
                    ? ' (Salió: '.Carbon::parse($cliente->pivot->fecha_salida)->format('d/m/Y').')'
                    : '';

                return ($cliente->persona
                    ? $cliente->persona->nombre.' '.$cliente->persona->apellidos
                    : 'Cliente #'.$cliente->id).$fechaSalida;
            })
            ->implode(', ');
    }

    /**
     * Derived member count. Grupos no longer store numero_integrantes.
     */
    public function getNumeroIntegrantesRealAttribute(): int
    {
        return $this->clientes()->count();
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
            $asesorId = Asesor::query()->where('user_id', $user->id)->value('id');

            return $asesorId
                ? $query->where('grupos.asesor_id', $asesorId)
                : $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }
}
