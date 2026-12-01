<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Participacion;
use App\Models\Persona;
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
            'cliente_id' => fn () => self::cliente()->id,
            'monto_participacion' => '500.00',
            'estado' => 'activa',
        ];
    }

    private static function cliente(): Cliente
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
