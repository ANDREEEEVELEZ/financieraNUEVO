<?php

namespace Database\Seeders;

use App\Enums\EstadoRegistro;
use App\Models\TramoCredito;
use Illuminate\Database\Seeder;

class TramoCreditoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('credito.tramos') as $ciclo => $tramo) {
            TramoCredito::query()->updateOrCreate(
                ['ciclo' => $ciclo],
                [
                    'monto_min' => $tramo['monto_min'],
                    'monto_max' => $tramo['monto_max'],
                    'estado' => EstadoRegistro::Activo->value,
                ],
            );
        }
    }
}
