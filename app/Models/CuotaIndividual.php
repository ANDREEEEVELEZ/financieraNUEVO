<?php

namespace App\Models;

use App\Enums\EstadoCuota;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CuotaIndividual extends DomainModel
{
    protected $table = 'cuota_individual';

    protected $fillable = [
        'participacion_id',
        'numero_cuota',
        'fecha_vencimiento',
        'monto_capital',
        'monto_interes',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'participacion_id' => 'integer',
            'numero_cuota' => 'integer',
            'fecha_vencimiento' => 'date',
            'monto_capital' => 'decimal:2',
            'monto_interes' => 'decimal:2',
            'monto_total' => 'decimal:2',
            'estado' => EstadoCuota::class,
        ];
    }

    public function participacion(): BelongsTo
    {
        return $this->belongsTo(Participacion::class, 'participacion_id');
    }

    public function detallesPago(): HasMany
    {
        return $this->hasMany(DetallePago::class, 'cuota_individual_id');
    }

    public function mora(): HasOne
    {
        return $this->hasOne(Mora::class, 'cuota_individual_id');
    }

    protected function retire(): void
    {
        throw new \LogicException('Installment debt cannot be forgiven through delete().');
    }
}
