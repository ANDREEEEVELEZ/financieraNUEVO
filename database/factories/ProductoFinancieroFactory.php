<?php

namespace Database\Factories;

use App\Models\ProductoFinanciero;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductoFinanciero>
 */
class ProductoFinancieroFactory extends Factory
{
    protected $model = ProductoFinanciero::class;

    public function definition(): array
    {
        return [
            'codigo' => 'GRP-'.$this->faker->unique()->numerify('####'),
            'nombre' => 'Crédito grupal semanal',
            'tipo' => 'grupal',
            'tasa_interes' => '5.000',
            'tasa_mora' => '1.500',
            'frecuencia_pago' => 'semanal',
            'periodo_tasa_interes' => 'semanal',
            'tipo_calculo_interes' => 'flat',
            'plazo_min_cuotas' => 4,
            'plazo_max_cuotas' => 16,
            'monto_min' => '100.00',
            'monto_max' => '5000.00',
            'integrantes_min' => 3,
            'integrantes_max' => 10,
            'max_prestamos_activos_por_cliente' => 1,
            'dias_recuperacion' => null,
            'vigencia_desde' => now()->toDateString(),
            'vigencia_hasta' => now()->addYear()->toDateString(),
            'estado' => 'activo',
        ];
    }

    public function grupal(): static
    {
        return $this->state([
            'tipo' => 'grupal',
            'integrantes_min' => 3,
            'integrantes_max' => 10,
        ]);
    }

    public function individual(): static
    {
        return $this->state([
            'tipo' => 'individual',
            'integrantes_min' => null,
            'integrantes_max' => null,
        ]);
    }
}
