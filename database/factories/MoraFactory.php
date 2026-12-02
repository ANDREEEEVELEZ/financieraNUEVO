<?php

namespace Database\Factories;

use App\Models\CuotaIndividual;
use App\Models\Mora;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mora>
 */
class MoraFactory extends Factory
{
    protected $model = Mora::class;

    public function definition(): array
    {
        return [
            'cuota_individual_id' => CuotaIndividual::factory(),
            'dias_atraso' => 0,
            'monto_mora' => '0.00',
            'fecha_calculo' => now()->toDateString(),
            'estado' => 'pendiente',
        ];
    }
}
