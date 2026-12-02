<?php

namespace App\Models;

use App\Enums\EstadoMovimiento;
use App\Models\Builders\ReadOnlyBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimientoFinanciero extends DomainModel
{
    public function newEloquentBuilder($query): ReadOnlyBuilder
    {
        return new ReadOnlyBuilder($query);
    }

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new \LogicException('Posted ledger entries cannot be rewritten.');
        }

        return parent::save($options);
    }

    protected function retire(): void
    {
        throw new \LogicException('Ledger entries are preserved; reversal requires a counterentry.');
    }

    protected $table = 'movimiento_financiero';

    protected $fillable = ['tipo', 'concepto', 'monto', 'fecha', 'referencia_tipo', 'referencia_id', 'categoria_id', 'creado_por_id', 'estado'];

    protected $casts = ['monto' => 'decimal:2', 'fecha' => 'datetime', 'estado' => EstadoMovimiento::class];

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }
}
