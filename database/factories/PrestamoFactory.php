<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\Prestamo;
use App\Models\ProductoFinanciero;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prestamo>
 */
class PrestamoFactory extends Factory
{
    protected $model = Prestamo::class;

    public function definition(): array
    {
        return [
            'producto_financiero_id' => ProductoFinanciero::factory(),
            'grupo_id' => fn () => Grupo::factory()->create(['nombre' => 'Grupo de prueba', 'calificacion' => null])->id,
            'cliente_id' => null,
            'asesor_id' => fn (array $attributes) => $attributes['grupo_id'] !== null
                ? (int) Grupo::query()->findOrFail($attributes['grupo_id'])->asesor_id
                : (int) Cliente::query()->findOrFail($attributes['cliente_id'])->asesor_id,
            'asesor_origen_id' => fn (array $attributes) => $attributes['asesor_id'],
            'tipo' => 'grupal',
            'monto_solicitado' => '1000.00',
            'monto_aprobado' => null,
            'monto_final' => null,
            'tasa_interes' => '5.000',
            'tasa_mora' => '1.500',
            'frecuencia_pago' => 'semanal',
            'periodo_tasa_interes' => 'semanal',
            'tipo_calculo_interes' => 'flat',
            'numero_cuotas' => 8,
            'fecha_solicitud' => now()->toDateString(),
            'fecha_aprobacion' => null,
            'fecha_firma' => null,
            'fecha_desembolso' => null,
            'origen' => null,
            'prestamo_origen_id' => null,
            'estado' => 'pendiente',
        ];
    }

    public function aprobado(): static
    {
        return $this->state([
            'estado' => 'aprobado',
            'monto_aprobado' => '1000.00',
            'fecha_aprobacion' => now()->toDateString(),
        ]);
    }

    public function activo(): static
    {
        return $this->state([
            'estado' => 'activo',
            'monto_aprobado' => '1000.00',
            'monto_final' => '1000.00',
            'fecha_aprobacion' => now()->toDateString(),
            'fecha_firma' => now()->toDateString(),
            'fecha_desembolso' => now()->toDateString(),
        ]);
    }

    public function individual(): static
    {
        return $this->state([
            'tipo' => 'individual',
            'grupo_id' => null,
            'cliente_id' => fn () => Cliente::factory()->create()->id,
            'producto_financiero_id' => ProductoFinanciero::factory()->individual(),
        ]);
    }
}
