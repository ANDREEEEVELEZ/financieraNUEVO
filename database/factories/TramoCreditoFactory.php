<?php

namespace Database\Factories;

use App\Enums\EstadoRegistro;
use App\Models\TramoCredito;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TramoCredito>
 */
class TramoCreditoFactory extends Factory
{
    protected $model = TramoCredito::class;

    public function definition(): array
    {
        return [
            'ciclo' => $this->faker->unique()->numberBetween(1, 5),
            'monto_min' => '400.00',
            'monto_max' => (string) ($this->faker->numberBetween(4, 10) * 100).'.00',
            'plazo_min_cuotas' => null,
            'plazo_max_cuotas' => null,
            'estado' => EstadoRegistro::Activo->value,
        ];
    }
}
