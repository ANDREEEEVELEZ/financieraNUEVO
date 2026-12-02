<?php

namespace Database\Seeders;

use App\Enums\Elegibilidad;
use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Synthetic portfolio so the advisor screen has rows after a fresh seed.
 *
 * It also grants the demo operator the super_admin role, which is the only
 * role that can reach the advisor catalog. No real personal data is stored.
 */
class CarteraDemoSeeder extends Seeder
{
    public function run(): void
    {
        $advisorRole = Role::findOrCreate('Asesor', 'web');
        Role::findOrCreate('super_admin', 'web');

        $operator = User::query()->where('email', 'test@example.com')->first();
        $operator?->assignRole('super_admin');

        if (Asesor::query()->where('codigo_asesor', 'ASR-0001')->exists()) {
            return;
        }

        $persona = Persona::factory()->create([
            'nombre' => 'Asesor',
            'apellidos' => 'Demo',
            'correo' => 'asesor.demo.persona@example.test',
        ]);

        $user = User::factory()->create([
            'name' => 'Asesor Demo',
            'email' => 'asesor.demo@example.test',
        ]);
        $user->assignRole($advisorRole);

        $asesor = Asesor::factory()->create([
            'persona_id' => $persona->id,
            'user_id' => $user->id,
            'codigo_asesor' => 'ASR-0001',
            'fecha_ingreso' => now()->toDateString(),
            'estado' => EstadoRegistro::Activo->value,
        ]);

        $grupo = Grupo::factory()->create([
            'asesor_id' => $asesor->id,
            'creado_por_id' => $operator?->id ?? $user->id,
            'nombre' => 'Grupo Demo',
            'fecha_registro' => now()->toDateString(),
            'estado' => EstadoRegistro::Activo->value,
        ]);

        Cliente::factory()->count(3)->create([
            'asesor_id' => $asesor->id,
            'creado_por_id' => $operator?->id ?? $user->id,
            'ciclo' => 1,
            'elegibilidad' => Elegibilidad::Apto->value,
        ])->each(function (Cliente $cliente, int $index) use ($grupo): void {
            GrupoCliente::factory()->create([
                'grupo_id' => $grupo->id,
                'cliente_id' => $cliente->id,
                'rol' => $index === 0 ? GrupoCliente::ROL_LIDER : GrupoCliente::ROL_MIEMBRO,
            ]);
        });
    }
}
