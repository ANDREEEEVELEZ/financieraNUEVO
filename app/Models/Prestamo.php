<?php

namespace App\Models;

use App\Enums\EstadoPrestamo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Prestamo extends DomainModel
{
    protected $table = 'prestamos';

    protected $fillable = [
        'producto_financiero_id',
        'grupo_id',
        'cliente_id',
        'asesor_id',
        'tipo',
        'monto_solicitado',
        'monto_aprobado',
        'monto_final',
        'tasa_interes',
        'tasa_mora',
        'frecuencia_pago',
        'numero_cuotas',
        'fecha_solicitud',
        'fecha_aprobacion',
        'fecha_firma',
        'fecha_desembolso',
        'origen',
        'prestamo_origen_id',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'producto_financiero_id' => 'integer',
            'grupo_id' => 'integer',
            'cliente_id' => 'integer',
            'asesor_id' => 'integer',
            'prestamo_origen_id' => 'integer',
            'monto_solicitado' => 'decimal:2',
            'monto_aprobado' => 'decimal:2',
            'monto_final' => 'decimal:2',
            'tasa_interes' => 'decimal:3',
            'tasa_mora' => 'decimal:3',
            'numero_cuotas' => 'integer',
            'fecha_solicitud' => 'date',
            'fecha_aprobacion' => 'date',
            'fecha_firma' => 'date',
            'fecha_desembolso' => 'date',
            'estado' => EstadoPrestamo::class,
        ];
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function asesor(): BelongsTo
    {
        return $this->belongsTo(Asesor::class, 'asesor_id');
    }

    public function productoFinanciero(): BelongsTo
    {
        return $this->belongsTo(ProductoFinanciero::class, 'producto_financiero_id');
    }

    public function participaciones(): HasMany
    {
        return $this->hasMany(Participacion::class, 'prestamo_id');
    }

    /**
     * Individual quotas reached through the participations of the loan.
     */
    public function cuotas(): HasManyThrough
    {
        return $this->hasManyThrough(
            CuotaIndividual::class,
            Participacion::class,
            'prestamo_id',
            'participacion_id',
            'id',
            'id',
        );
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'prestamo_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(PrestamoHistorial::class, 'prestamo_id');
    }

    /**
     * Portfolio scope shared by resources, policies, reports and services.
     *
     * A direct advisor assignment always wins, even after the group was
     * reassigned. Group ownership is only a fallback for loans without a
     * direct advisor. Inactive accounts or profiles and unknown roles fail
     * closed.
     */
    public function scopeVisiblePorUsuario(Builder $query, User $user): Builder
    {
        if (! $user->hasActiveAccess()) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            return $query;
        }

        if (! $user->hasRole('Asesor') || $user->asesor?->id === null) {
            return $query->whereRaw('1 = 0');
        }

        $asesorId = (int) $user->asesor->id;

        return $query->where(function (Builder $owner) use ($asesorId): void {
            $owner->where('prestamos.asesor_id', $asesorId)
                ->orWhere(function (Builder $fallback) use ($asesorId): void {
                    $fallback->whereNull('prestamos.asesor_id')
                        ->whereHas('grupo', fn (Builder $grupo): Builder => $grupo->where('grupos.asesor_id', $asesorId));
                });
        });
    }

    protected function retire(): void
    {
        throw new \LogicException('Loans must be cancelled through an authorized workflow, never through delete().');
    }
}
