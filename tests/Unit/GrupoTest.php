<?php

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoRegistro;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, RefreshDatabase::class);

describe('Modelo Grupo', function () {
    it('crea un grupo con el esquema aprobado', function () {
        $grupo = Grupo::factory()->create();

        expect($grupo)->toBeInstanceOf(Grupo::class)
            ->and($grupo->estado)->toBe(EstadoRegistro::Activo)
            ->and(Schema::hasColumn('grupos', 'numero_integrantes'))->toBeFalse();
    });

    it('relaciona integrantes actuales y conserva su estado de membresia', function () {
        $service = app(GrupoMembershipService::class);
        $grupo = Grupo::factory()->create();
        $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);

        $membership = $service->addMember($grupo, $cliente);

        expect($grupo->clientes()->where('clientes.id', $cliente->id)->exists())->toBeTrue()
            ->and($membership->estado)->toBe(EstadoRegistro::Activo)
            ->and($membership->fecha_ingreso)->not->toBeNull()
            ->and($grupo->exIntegrantes()->count())->toBe(0);
    });

    it('mueve al integrante al historial y desactiva el grupo vacio', function () {
        $service = app(GrupoMembershipService::class);
        $grupo = Grupo::factory()->create();
        $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);

        $service->addMember($grupo, $cliente);
        $membership = $service->removeMember($grupo, $cliente);

        expect($grupo->clientes()->count())->toBe(0)
            ->and($grupo->exIntegrantes()->where('clientes.id', $cliente->id)->exists())->toBeTrue()
            ->and($grupo->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
            ->and($membership->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
            ->and($membership->fresh()->fecha_salida)->not->toBeNull()
            ->and(GrupoCliente::query()->whereKey($membership->id)->exists())->toBeTrue();
    });

    it('deriva el numero de integrantes sin contador almacenado', function () {
        $service = app(GrupoMembershipService::class);
        $grupo = Grupo::factory()->create();
        $clientes = Cliente::factory()->count(2)->create(['asesor_id' => $grupo->asesor_id]);

        foreach ($clientes as $cliente) {
            $service->addMember($grupo, $cliente);
        }

        expect($grupo->numero_integrantes_real)->toBe(2);

        $service->removeMember($grupo, $clientes->first());

        expect($grupo->numero_integrantes_real)->toBe(1);
    });

    it('rechaza remover al lider mientras queden integrantes', function () {
        $service = app(GrupoMembershipService::class);
        $grupo = Grupo::factory()->create();
        $lider = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
        $miembro = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);

        $service->addMember($grupo, $lider, null, GrupoCliente::ROL_LIDER);
        $service->addMember($grupo, $miembro);

        expect(fn () => $service->removeMember($grupo, $lider))
            ->toThrow(DomainException::class, 'No se puede remover al líder grupal. Primero debe asignar un nuevo líder.');
    });

    it('cierra el scope de cartera para un usuario sin rol autorizado', function () {
        Grupo::factory()->count(2)->create();
        $user = User::factory()->create();

        expect(Grupo::visiblePorUsuario($user)->count())->toBe(0);
    });
});
