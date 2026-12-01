<?php

namespace Database\Factories;

use App\Models\Prestamo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PagoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'prestamo_id' => Prestamo::factory()->activo(),
            'monto' => '110.00', 'metodo' => 'efectivo',
            'codigo_operacion' => fake()->unique()->uuid(), 'fecha_pago' => now(),
            'registrado_por_id' => User::factory(), 'estado' => 'registrado',
        ];
    }
}
