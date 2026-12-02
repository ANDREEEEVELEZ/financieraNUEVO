<?php

namespace App\Models;

use App\Enums\EstadoPago;
use App\Models\Concerns\ProtectsPostedFinancialData;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pago extends DomainModel
{
    use ProtectsPostedFinancialData;

    protected function retire(): void
    {
        throw new \LogicException('Posted payments must be reversed through PagoService.');
    }

    protected $table = 'pagos';

    protected $fillable = ['prestamo_id', 'monto', 'metodo', 'codigo_operacion', 'fecha_pago', 'registrado_por_id', 'estado'];

    protected $casts = ['monto' => 'decimal:2', 'fecha_pago' => 'datetime', 'estado' => EstadoPago::class];

    public function prestamo(): BelongsTo
    {
        return $this->belongsTo(Prestamo::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePago::class, 'pago_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_id');
    }
}
