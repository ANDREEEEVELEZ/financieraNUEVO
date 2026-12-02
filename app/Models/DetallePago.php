<?php

namespace App\Models;

use App\Enums\EstadoDetallePago;
use App\Models\Concerns\ProtectsPostedFinancialData;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetallePago extends DomainModel
{
    use ProtectsPostedFinancialData;

    protected function retire(): void
    {
        throw new \LogicException('Payment allocations must be reversed with their payment.');
    }

    protected $table = 'detalles_pago';

    protected $fillable = ['pago_id', 'cuota_individual_id', 'monto_capital', 'monto_interes', 'monto_mora', 'estado'];

    protected $casts = [
        'monto_capital' => 'decimal:2', 'monto_interes' => 'decimal:2',
        'monto_mora' => 'decimal:2', 'estado' => EstadoDetallePago::class,
    ];

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class);
    }

    public function cuotaIndividual(): BelongsTo
    {
        return $this->belongsTo(CuotaIndividual::class);
    }
}
