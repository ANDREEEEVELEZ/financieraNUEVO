<?php

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

describe('Modelo Cliente', function () {
    it('crea un cliente con persona y asesor', function () {
        $cliente = Cliente::factory()->create();

        expect($cliente)->toBeInstanceOf(Cliente::class)
            ->and($cliente->persona)->toBeInstanceOf(Persona::class)
            ->and($cliente->asesor)->toBeInstanceOf(Asesor::class)
            ->and($cliente->estado)->toBe(EstadoRegistro::Activo);
    });

    it('retira logicamente al eliminar y conserva la fila', function () {
        $cliente = Cliente::factory()->create();
        $id = $cliente->id;

        expect($cliente->delete())->toBeTrue();

        $retirado = Cliente::find($id);
        expect($retirado)->not->toBeNull()
            ->and($retirado->estado)->toBe(EstadoRegistro::Inactivo);
    });

    it('lista activos e inactivos sin ocultar el historial', function () {
        Cliente::factory()->count(3)->create(['estado' => 'activo']);
        Cliente::factory()->count(2)->create(['estado' => 'inactivo']);

        $clientes = Cliente::all();

        expect($clientes)->toHaveCount(5)
            ->and($clientes->where('estado', EstadoRegistro::Activo))->toHaveCount(3)
            ->and($clientes->where('estado', EstadoRegistro::Inactivo))->toHaveCount(2);
    });

    it('detecta el grupo activo del cliente', function () {
        $service = app(GrupoMembershipService::class);
        $cliente = Cliente::factory()->create();
        $grupo = Grupo::factory()->create(['asesor_id' => $cliente->asesor_id]);

        $service->addMember($grupo, $cliente);

        expect($cliente->tieneGrupoActivo())->toBeTrue()
            ->and($cliente->grupo_activo?->id)->toBe($grupo->id);
    });

    it('rechaza pertenecer a dos grupos activos', function () {
        $service = app(GrupoMembershipService::class);
        $cliente = Cliente::factory()->create();
        $grupo = Grupo::factory()->create(['asesor_id' => $cliente->asesor_id]);
        $otroGrupo = Grupo::factory()->create(['asesor_id' => $cliente->asesor_id]);

        $service->addMember($grupo, $cliente);

        expect(fn () => $service->addMember($otroGrupo, $cliente))
            ->toThrow(DomainException::class, 'El cliente ya pertenece a un grupo activo.');
    });

    it('distingue grupos actuales de grupos anteriores', function () {
        $service = app(GrupoMembershipService::class);
        $cliente = Cliente::factory()->create();
        $primerGrupo = Grupo::factory()->create(['asesor_id' => $cliente->asesor_id]);
        $segundoGrupo = Grupo::factory()->create(['asesor_id' => $cliente->asesor_id]);

        $service->addMember($primerGrupo, $cliente);
        $service->removeMember($primerGrupo, $cliente);
        $service->addMember($segundoGrupo, $cliente);

        $cliente->refresh();

        expect($cliente->grupos()->count())->toBe(2)
            ->and($cliente->gruposActuales()->count())->toBe(1)
            ->and($cliente->gruposAnteriores()->count())->toBe(1)
            ->and($cliente->gruposActuales()->first()->id)->toBe($segundoGrupo->id);
    });

    it('cierra el scope de cartera para un usuario sin rol autorizado', function () {
        Cliente::factory()->count(2)->create();
        $user = User::factory()->create();

        expect(Cliente::visiblePorUsuario($user)->count())->toBe(0);
    });
});
