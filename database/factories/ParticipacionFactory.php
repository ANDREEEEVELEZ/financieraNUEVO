<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Participacion;
use App\Models\Prestamo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Participacion>
 */
class ParticipacionFactory extends Factory
{
    protected $model = Participacion::class;

    public function definition(): array
    {
        return [
            'prestamo_id' => Prestamo::factory(),
            'cliente_id' => fn () => Cliente::factory()->create()->id,
            'monto_participacion' => '500.00',
            'estado' => 'activa',
        ];
    }
}
