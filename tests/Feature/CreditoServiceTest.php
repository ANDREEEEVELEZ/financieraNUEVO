<?php

use App\Aplicacion\Credito\CreditoService;
use App\Enums\Elegibilidad;
use App\Enums\EstadoRegistro;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\TramoCredito;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    foreach (['super_admin', 'Asesor', 'Jefe de operaciones', 'Jefe de creditos'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    TramoCredito::factory()->create([
        'ciclo' => 1,
        'monto_min' => '400.00',
        'monto_max' => '700.00',
        'estado' => EstadoRegistro::Activo->value,
    ]);
});

it('offers the active tramo amounts in hundred steps', function (): void {
    $cliente = Cliente::factory()->create(['ciclo' => 1, 'elegibilidad' => Elegibilidad::Apto]);

    expect(app(CreditoService::class)->montosDisponibles($cliente))
        ->toBe(['400.00', '500.00', '600.00', '700.00']);
});

it('rejects a request when there is no active tramo for the cycle', function (): void {
    $cliente = Cliente::factory()->create(['ciclo' => 2, 'elegibilidad' => Elegibilidad::Apto]);

    expect(fn () => app(CreditoService::class)->montosDisponibles($cliente))
        ->toThrow(DomainException::class, 'No hay tramo activo para el ciclo 2.');

    expect(fn () => app(CreditoService::class)->assertSolicitable($cliente))
        ->toThrow(DomainException::class, 'No hay tramo activo para el ciclo 2.');
});

it('blocks requests for no_apto and inactive clients but keeps them in the portfolio', function (): void {
    $noApto = Cliente::factory()->create([
        'ciclo' => 1,
        'elegibilidad' => Elegibilidad::NoApto,
        'estado' => EstadoRegistro::Activo,
    ]);
    $grupo = Grupo::factory()->create(['asesor_id' => $noApto->asesor_id]);
    GrupoCliente::factory()->create(['grupo_id' => $grupo->id, 'cliente_id' => $noApto->id]);

    expect(fn () => app(CreditoService::class)->assertSolicitable($noApto))
        ->toThrow(DomainException::class, 'no_apto');

    expect($noApto->tieneGrupoActivo())->toBeTrue()
        ->and($noApto->estado)->toBe(EstadoRegistro::Activo);

    $retirado = Cliente::factory()->create([
        'ciclo' => 1,
        'elegibilidad' => Elegibilidad::Apto,
        'estado' => EstadoRegistro::Inactivo,
    ]);

    expect(fn () => app(CreditoService::class)->assertSolicitable($retirado))
        ->toThrow(DomainException::class, 'inactivo');
});

it('rejects an amount outside the active tramo and accepts one from the combo', function (): void {
    $cliente = Cliente::factory()->create(['ciclo' => 1, 'elegibilidad' => Elegibilidad::Apto]);
    $servicio = app(CreditoService::class);

    expect($servicio->assertSolicitable($cliente, '700.00')->ciclo)->toBe(1)
        ->and(fn () => $servicio->assertSolicitable($cliente, '750.00'))->toThrow(DomainException::class, 'monto')
        ->and(fn () => $servicio->assertSolicitable($cliente, '1100.00'))->toThrow(DomainException::class, 'monto');
});

it('records actor, date and motivo when Jefe de operaciones marks no_apto', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('Jefe de operaciones');
    $cliente = Cliente::factory()->create(['ciclo' => 3, 'elegibilidad' => Elegibilidad::Apto]);

    app(CreditoService::class)->cambiarElegibilidad($cliente, Elegibilidad::NoApto, 'Condonación parcial', $actor);

    expect($cliente->fresh()->elegibilidad)->toBe(Elegibilidad::NoApto)
        ->and($cliente->fresh()->motivo_no_apto)->toBe('Condonación parcial')
        ->and($cliente->fresh()->elegibilidad_por_id)->toBe($actor->id)
        ->and($cliente->fresh()->elegibilidad_en)->not->toBeNull()
        ->and($cliente->fresh()->ciclo)->toBe(3)
        ->and($cliente->fresh()->estado)->toBe(EstadoRegistro::Activo);
});

it('resets the cycle only on a manual decision of apto with motivo', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('Jefe de creditos');
    $cliente = Cliente::factory()->create(['ciclo' => 4, 'elegibilidad' => Elegibilidad::NoApto]);

    app(CreditoService::class)->cambiarElegibilidad($cliente, Elegibilidad::Apto, 'Acuerdo pagado', $actor);

    expect($cliente->fresh()->elegibilidad)->toBe(Elegibilidad::Apto)
        ->and($cliente->fresh()->ciclo)->toBe(1)
        ->and($cliente->fresh()->motivo_no_apto)->toBe('Acuerdo pagado')
        ->and($cliente->fresh()->elegibilidad_por_id)->toBe($actor->id);
});

it('rejects changes without motivo and from unauthorized actors', function (): void {
    $jefe = User::factory()->create();
    $jefe->assignRole('Jefe de creditos');
    $asesor = User::factory()->create();
    $asesor->assignRole('Asesor');
    $inactivo = User::factory()->create(['active' => false]);
    $inactivo->assignRole('Jefe de operaciones');
    $cliente = Cliente::factory()->create(['ciclo' => 2, 'elegibilidad' => Elegibilidad::Apto]);
    $servicio = app(CreditoService::class);
    $antes = $cliente->fresh()->getRawOriginal();

    expect(fn () => $servicio->cambiarElegibilidad($cliente, Elegibilidad::NoApto, '   ', $jefe))
        ->toThrow(DomainException::class, 'motivo');

    foreach ([$asesor, $inactivo] as $actor) {
        expect(fn () => $servicio->cambiarElegibilidad($cliente, Elegibilidad::NoApto, 'Sin permiso', $actor))
            ->toThrow(DomainException::class, 'autorizado');
    }

    expect($cliente->fresh()->getRawOriginal())->toBe($antes);
});
