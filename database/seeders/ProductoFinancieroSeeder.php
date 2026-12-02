<?php

namespace Database\Seeders;

use App\Enums\EstadoRegistro;
use App\Models\ProductoFinanciero;
use Illuminate\Database\Seeder;

class ProductoFinancieroSeeder extends Seeder
{
    public function run(): void
    {
        $base = [
            'tasa_interes' => '3.500',
            'tasa_mora' => '1.000',
            'frecuencia_pago' => 'semanal',
            'periodo_tasa_interes' => 'semanal',
            'tipo_calculo_interes' => 'flat',
            'plazo_min_cuotas' => 4,
            'plazo_max_cuotas' => 12,
            'monto_min' => '400.00',
            'monto_max' => '1000.00',
            'vigencia_desde' => now()->toDateString(),
            'estado' => EstadoRegistro::Activo->value,
        ];

        ProductoFinanciero::query()->firstOrCreate(
            ['codigo' => 'IND-BASE'],
            $base + [
                'nombre' => 'Crédito individual base',
                'tipo' => 'individual',
                'integrantes_min' => null,
                'integrantes_max' => null,
            ],
        );

        ProductoFinanciero::query()->firstOrCreate(
            ['codigo' => 'GRU-BASE'],
            $base + [
                'nombre' => 'Crédito grupal base',
                'tipo' => 'grupal',
                'integrantes_min' => 3,
                'integrantes_max' => 10,
            ],
        );
    }
}
