<?php

namespace Database\Factories;

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Cliente>
 */
class ClienteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'asesor_id' => Asesor::factory(),
            'infocorp' => $this->faker->randomElement(['normal', 'regular', 'dudoso']),
            'ciclo' => (string) $this->faker->numberBetween(1, 5),
            'condicion_vivienda' => $this->faker->randomElement(['propia', 'alquilada', 'familiar']),
            'actividad' => $this->faker->word(),
            'condicion_personal' => $this->faker->randomElement(['PEP', 'Capacitado', 'Iletrado']),
            'estado' => EstadoRegistro::Activo->value,
        ];
    }
}
