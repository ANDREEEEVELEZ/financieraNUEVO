<?php

namespace Database\Factories;

use App\Enums\EstadoRegistro;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\GrupoCliente>
 */
class GrupoClienteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'grupo_id' => Grupo::factory(),
            'cliente_id' => Cliente::factory(),
            'rol' => $this->faker->randomElement([GrupoCliente::ROL_MIEMBRO, GrupoCliente::ROL_LIDER]),
            'fecha_ingreso' => now()->toDateString(),
            'fecha_salida' => null,
            'estado' => EstadoRegistro::Activo->value,
        ];
    }
}
