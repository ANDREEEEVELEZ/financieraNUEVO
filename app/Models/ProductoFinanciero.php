<?php

namespace App\Models;

use App\Enums\EstadoRegistro;

class ProductoFinanciero extends DomainModel
{
    protected $table = 'producto_financiero';

    protected $fillable = [
        'codigo',
        'nombre',
        'tipo',
        'tasa_interes',
        'tasa_mora',
        'frecuencia_pago',
        'periodo_tasa_interes',
        'tipo_calculo_interes',
        'plazo_min_cuotas',
        'plazo_max_cuotas',
        'monto_min',
        'monto_max',
        'integrantes_min',
        'integrantes_max',
        'max_prestamos_activos_por_cliente',
        'dias_recuperacion',
        'vigencia_desde',
        'vigencia_hasta',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'tasa_interes' => 'decimal:3',
            'tasa_mora' => 'decimal:3',
            'plazo_min_cuotas' => 'integer',
            'plazo_max_cuotas' => 'integer',
            'monto_min' => 'decimal:2',
            'monto_max' => 'decimal:2',
            'integrantes_min' => 'integer',
            'integrantes_max' => 'integer',
            'max_prestamos_activos_por_cliente' => 'integer',
            'dias_recuperacion' => 'integer',
            'vigencia_desde' => 'date',
            'vigencia_hasta' => 'date',
            'estado' => EstadoRegistro::class,
        ];
    }
}
