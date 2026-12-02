<?php

namespace App\Models;

use App\Enums\EstadoRegistro;

class TramoCredito extends DomainModel
{
    protected $table = 'tramos_credito';

    protected $fillable = [
        'ciclo',
        'monto_min',
        'monto_max',
        'plazo_min_cuotas',
        'plazo_max_cuotas',
        'max_atraso_cuota_dias',
        'max_atraso_total_dias',
        'requiere_pago_integro',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'ciclo' => 'integer',
            'monto_min' => 'decimal:2',
            'monto_max' => 'decimal:2',
            'plazo_min_cuotas' => 'integer',
            'plazo_max_cuotas' => 'integer',
            'max_atraso_cuota_dias' => 'integer',
            'max_atraso_total_dias' => 'integer',
            'requiere_pago_integro' => 'boolean',
            'estado' => EstadoRegistro::class,
        ];
    }

    protected function retire(): void
    {
        $this->estado = EstadoRegistro::Inactivo;
    }
}
