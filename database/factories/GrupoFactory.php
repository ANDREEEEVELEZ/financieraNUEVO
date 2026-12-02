<?php

namespace Database\Factories;

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Grupo>
 */
class GrupoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'asesor_id' => Asesor::factory(),
            'creado_por_id' => User::factory(),
            'asesor_desde' => now()->toDateString(),
            'asesor_asignado_por_id' => null,
            'nombre' => 'Grupo '.$this->faker->unique()->numberBetween(1, 100000),
            'fecha_registro' => now()->toDateString(),
            'calificacion' => (string) $this->faker->numberBetween(1, 10),
            'estado' => EstadoRegistro::Activo->value,
        ];
    }
}
