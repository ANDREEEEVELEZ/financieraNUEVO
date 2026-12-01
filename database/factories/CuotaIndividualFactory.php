<?php

namespace Database\Factories;

use App\Models\CuotaIndividual;
use App\Models\Participacion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CuotaIndividual>
 */
class CuotaIndividualFactory extends Factory
{
    protected $model = CuotaIndividual::class;

    public function definition(): array
    {
        return [
            'participacion_id' => Participacion::factory(),
            'numero_cuota' => 1,
            'fecha_vencimiento' => now()->addWeek()->toDateString(),
            'monto_capital' => '100.00',
            'monto_interes' => '10.00',
            'estado' => 'pendiente',
        ];
    }
}
