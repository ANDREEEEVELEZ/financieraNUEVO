<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\Persona;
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
            'grupo_id' => fn () => self::grupoGrupal()->id,
            'cliente_id' => null,
            'asesor_id' => null,
            'tipo' => 'grupal',
            'monto_solicitado' => '1000.00',
            'monto_aprobado' => null,
            'monto_final' => null,
            'tasa_interes' => '5.000',
            'tasa_mora' => '1.500',
            'frecuencia_pago' => 'semanal',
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
            'cliente_id' => fn () => self::clienteIndividual()->id,
            'producto_financiero_id' => ProductoFinanciero::factory()->individual(),
        ]);
    }

    private static function grupoGrupal(): Grupo
    {
        return Grupo::query()->create([
            'asesor_id' => null,
            'nombre' => 'Grupo de prueba',
            'fecha_registro' => now()->toDateString(),
            'calificacion' => null,
            'estado' => 'activo',
        ]);
    }

    private static function clienteIndividual(): Cliente
    {
        return Cliente::query()->create([
            'persona_id' => Persona::factory()->create()->id,
            'asesor_id' => null,
            'infocorp' => null,
            'ciclo' => null,
            'condicion_vivienda' => null,
            'actividad' => null,
            'condicion_personal' => null,
            'estado' => 'activo',
        ]);
    }
}
