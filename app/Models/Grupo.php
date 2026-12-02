<?php

namespace App\Models;

use App\Enums\EstadoRegistro;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Grupo extends DomainModel
{
    public const ESTADOS_PRESTAMO_NO_TERMINALES = [
        'pendiente',
        'observado',
        'aprobado',
        'firmado',
        'activo',
    ];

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
        return $this->prestamos()
            ->whereIn('estado', self::ESTADOS_PRESTAMO_NO_TERMINALES)
            ->exists();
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
        return $this->clientes()->with('persona')->get()->map(function (Cliente $cliente): string {
            return $cliente->persona->nombre.' '.$cliente->persona->apellidos;
        })->implode(', ');
    }

    public function getExIntegrantesNombresAttribute(): string
    {
        return $this->exIntegrantes()->with('persona')->get()->map(function (Cliente $cliente): string {
            $fechaSalida = $cliente->pivot->fecha_salida
                ? ' (Salió: '.Carbon::parse($cliente->pivot->fecha_salida)->format('d/m/Y').')'
                : '';

            return $cliente->persona->nombre.' '.$cliente->persona->apellidos.$fechaSalida;
        })->implode(', ');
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
