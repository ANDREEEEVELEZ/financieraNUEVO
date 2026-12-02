<?php

namespace App\Models;

use App\Models\Builders\ReadOnlyBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Read-only projection of the group installment view v_cuotas_grupales.
 *
 * The view groups atomic cuota_individual rows per loan and installment
 * number. It has no own primary key, so identity is the (prestamo_id,
 * numero_cuota) pair; no synthetic primary key is declared.
 */
class CuotaGrupal extends Model
{
    protected $table = 'v_cuotas_grupales';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'prestamo_id' => 'integer',
            'numero_cuota' => 'integer',
            'fecha_vencimiento' => 'date',
            'monto_capital' => 'decimal:2',
            'monto_interes' => 'decimal:2',
            'monto_total' => 'decimal:2',
            'pagado_capital' => 'decimal:2',
            'pagado_interes' => 'decimal:2',
            'condonado_capital' => 'decimal:2',
            'condonado_interes' => 'decimal:2',
            'saldo_capital' => 'decimal:2',
            'saldo_interes' => 'decimal:2',
            'saldo_total' => 'decimal:2',
            'integrantes' => 'integer',
            'cuotas_cerradas' => 'integer',
        ];
    }

    public function newEloquentBuilder($query): ReadOnlyBuilder
    {
        return new ReadOnlyBuilder($query);
    }

    public function prestamo(): BelongsTo
    {
        return $this->belongsTo(Prestamo::class, 'prestamo_id');
    }

    public function save(array $options = []): bool
    {
        throw new LogicException('CuotaGrupal is a read-only projection and cannot be saved.');
    }

    public function delete()
    {
        throw new LogicException('CuotaGrupal is a read-only projection and cannot be deleted.');
    }

    public function forceDelete()
    {
        throw new LogicException('CuotaGrupal is a read-only projection and cannot be deleted.');
    }
}
