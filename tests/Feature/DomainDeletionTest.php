<?php

it('retires an authentication account without physically removing its audit identity', function () {
    $user = \App\Models\User::factory()->create(['email' => 'retain@example.test']);
    $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Asesor', 'web'));
    expect($user->delete())->toBeTrue();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'active' => false, 'email' => 'retain@example.test']);
    expect($user->fresh()->hasRole('Asesor'))->toBeTrue();
});

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\Persona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

describe('Borrado fisico de dominio', function () {
    it('retira cada modelo en lugar de borrar la fila', function () {
        $records = [
            Persona::factory()->create(),
            Asesor::factory()->create(),
            Cliente::factory()->create(),
            Grupo::factory()->create(),
            GrupoCliente::factory()->create(),
        ];

        foreach ($records as $record) {
            $id = $record->getKey();

            expect($record->delete())->toBeTrue();

            $retirado = $record->newQuery()->find($id);

            expect($retirado)->not->toBeNull()
                ->and($retirado->estado)->toBe(EstadoRegistro::Inactivo);
        }
    });

    it('rechaza el borrado masivo por query', function () {
        $grupo = Grupo::factory()->create();

        expect(fn () => Grupo::query()->whereKey($grupo->id)->delete())
            ->toThrow(LogicException::class);

        expect(Grupo::find($grupo->id))->not->toBeNull();
    });

    it('rechaza force delete', function () {
        $grupo = Grupo::factory()->create();

        expect(fn () => $grupo->forceDelete())->toThrow(LogicException::class);
        expect(Grupo::find($grupo->id))->not->toBeNull();
    });

    it('permite retirar por update sin interceptar SQL directo', function () {
        $grupo = Grupo::factory()->create();

        Grupo::query()
            ->whereKey($grupo->id)
            ->update(['estado' => EstadoRegistro::Inactivo->value]);

        expect($grupo->fresh()->estado)->toBe(EstadoRegistro::Inactivo);

        $directo = DB::table('grupos')->where('id', $grupo->id)->exists();
        expect($directo)->toBeTrue();
    });
});
