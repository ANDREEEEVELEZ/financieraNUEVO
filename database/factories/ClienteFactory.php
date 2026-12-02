<?php

namespace Database\Factories;

use App\Enums\Elegibilidad;
use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Persona;
use App\Models\User;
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
            'creado_por_id' => User::factory(),
            'asesor_desde' => now()->toDateString(),
            'asesor_asignado_por_id' => null,
            'infocorp' => $this->faker->randomElement(['normal', 'regular', 'dudoso']),
            'ciclo' => $this->faker->numberBetween(1, 5),
            'elegibilidad' => Elegibilidad::Apto->value,
            'motivo_no_apto' => null,
            'castigo_hasta' => null,
            'elegibilidad_por_id' => null,
            'elegibilidad_en' => null,
            'condicion_vivienda' => $this->faker->randomElement(['propia', 'alquilada', 'familiar']),
            'actividad' => $this->faker->word(),
            'condicion_personal' => $this->faker->randomElement(['PEP', 'Capacitado', 'Iletrado']),
            'estado' => EstadoRegistro::Activo->value,
        ];
    }
}
