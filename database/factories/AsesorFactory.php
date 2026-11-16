<?php

namespace Database\Factories;

use App\Enums\EstadoRegistro;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Asesor>
 */
class AsesorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'user_id' => User::factory(),
            'codigo_asesor' => 'ASR-'.str_pad((string) $this->faker->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'fecha_ingreso' => now()->toDateString(),
            'estado' => EstadoRegistro::Activo->value,
        ];
    }
}
