<?php

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoPrestamo;
use App\Enums\EstadoRegistro;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\GuardsTestDatabase;

uses(GuardsTestDatabase::class);

it('rejects departures before entry without changing membership or portfolios', function (string $operation): void {
    $source = Grupo::factory()->create();
    $destination = Grupo::factory()->create();
    $client = Cliente::factory()->create(['asesor_id' => $source->asesor_id]);
    $membership = $this->service->addMember($source, $client, '2026-02-10');
    $before = $membership->fresh()->getRawOriginal();
    $sourceBefore = $source->fresh()->getRawOriginal();
    $destinationBefore = $destination->fresh()->getRawOriginal();
    $clientBefore = $client->fresh()->getRawOriginal();

    expect(fn () => $operation === 'remove'
        ? $this->service->removeMember($source, $client, '2026-02-09')
        : $this->service->transferMember($source, $destination, $client, '2026-02-09'))
        ->toThrow(DomainException::class);

    expect($membership->fresh()->getRawOriginal())->toBe($before)
        ->and($source->fresh()->getRawOriginal())->toBe($sourceBefore)
        ->and($destination->fresh()->getRawOriginal())->toBe($destinationBefore)
        ->and($client->fresh()->getRawOriginal())->toBe($clientBefore)
        ->and(GrupoCliente::where('cliente_id', $client->id)->count())->toBe(1);
})->with(['remove', 'transfer']);

it('allows departure on the entry date', function (string $operation): void {
    $source = Grupo::factory()->create();
    $destination = Grupo::factory()->create();
    $client = Cliente::factory()->create(['asesor_id' => $source->asesor_id]);
    $membership = $this->service->addMember($source, $client, '2026-02-10');

    if ($operation === 'remove') {
        $this->service->removeMember($source, $client, '2026-02-10');
    } else {
        $this->service->transferMember($source, $destination, $client, '2026-02-10');
        expect($destination->clientes()->whereKey($client->id)->exists())->toBeTrue();
    }

    expect($membership->fresh()->fecha_salida->toDateString())->toBe('2026-02-10')
        ->and($membership->fresh()->estado)->toBe(EstadoRegistro::Inactivo);
})->with(['remove', 'transfer']);

beforeEach(function (): void {
    $this->service = app(GrupoMembershipService::class);
    $this->productoId = DB::table('producto_financiero')->insertGetId([
        'codigo' => 'PRD-'.Str::random(6),
        'nombre' => 'Grupal Emprendedor',
        'tipo' => 'grupal',
        'tasa_interes' => 3.5,
        'tasa_mora' => 1.0,
        'frecuencia_pago' => 'mensual',
        'plazo_min_cuotas' => 8,
        'plazo_max_cuotas' => 16,
        'monto_min' => 500,
        'monto_max' => 5000,
        'integrantes_min' => 4,
        'integrantes_max' => 6,
        'max_prestamos_activos_por_cliente' => 1,
        'vigencia_desde' => '2026-01-01',
        'periodo_tasa_interes' => 'mensual',
        'estado' => 'activo',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

it('puede remover integrante sin prestamos', function (): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);

    $this->service->addMember($grupo, $cliente);

    $this->assertTrue($grupo->clientes()->where('clientes.id', $cliente->id)->exists());

    $membership = $this->service->removeMember($grupo, $cliente);

    $this->assertFalse($grupo->clientes()->where('clientes.id', $cliente->id)->exists());
    $this->assertTrue($grupo->exIntegrantes()->where('clientes.id', $cliente->id)->exists());
    $this->assertSame(EstadoRegistro::Inactivo, $membership->fresh()->estado);
    $this->assertNotNull($membership->fresh()->fecha_salida);
    $this->assertSame(EstadoRegistro::Inactivo, $grupo->fresh()->estado);
});

it('no puede remover integrante con prestamo no terminal', function (string $estado): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);

    $this->service->addMember($grupo, $cliente);
    $this->newLoan($grupo, $estado);

    $this->expectException(DomainException::class);
    $this->expectExceptionMessage('No se puede remover integrantes de un grupo con préstamos activos.');

    $this->service->removeMember($grupo, $cliente);
})->with('nonTerminalLoanStates');

it('puede remover integrante con prestamo terminal', function (string $estado): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);

    $this->service->addMember($grupo, $cliente);
    $this->newLoan($grupo, $estado);

    $this->service->removeMember($grupo, $cliente);

    $this->assertFalse($grupo->clientes()->where('clientes.id', $cliente->id)->exists());
})->with('terminalLoanStates');

dataset('nonTerminalLoanStates', array_map(fn (string $estado): array => [$estado], Grupo::estadosPrestamoNoTerminales()));

dataset('terminalLoanStates', array_map(fn (string $estado): array => [$estado],
    array_map(fn (EstadoPrestamo $estado): string => $estado->value,
        array_filter(EstadoPrestamo::cases(), fn (EstadoPrestamo $estado): bool => $estado->esTerminal()))));

it('puede transferir integrante sin prestamos', function (): void {
    $grupoOrigen = Grupo::factory()->create();
    $grupoDestino = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupoOrigen->asesor_id]);

    $this->service->addMember($grupoOrigen, $cliente);

    $membership = $this->service->transferMember($grupoOrigen, $grupoDestino, $cliente);

    $this->assertFalse($grupoOrigen->clientes()->where('clientes.id', $cliente->id)->exists());
    $this->assertTrue($grupoOrigen->exIntegrantes()->where('clientes.id', $cliente->id)->exists());
    $this->assertTrue($grupoDestino->clientes()->where('clientes.id', $cliente->id)->exists());
    $this->assertSame($grupoDestino->id, $membership->grupo_id);
    $this->assertSame(EstadoRegistro::Activo, $membership->fresh()->estado);
    $this->assertSame($grupoDestino->asesor_id, $cliente->fresh()->asesor_id);
});

it('transferencia falla si el destino ya tiene al integrante', function (): void {
    $grupoOrigen = Grupo::factory()->create();
    $grupoDestino = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupoOrigen->asesor_id]);

    $this->service->addMember($grupoOrigen, $cliente);

    GrupoCliente::create([
        'grupo_id' => $grupoDestino->id,
        'cliente_id' => $cliente->id,
        'rol' => GrupoCliente::ROL_MIEMBRO,
        'fecha_ingreso' => now()->toDateString(),
        'fecha_salida' => null,
        'estado' => EstadoRegistro::Activo,
    ]);

    try {
        $this->service->transferMember($grupoOrigen, $grupoDestino, $cliente);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('El cliente ya pertenece activamente al grupo destino.', $exception->getMessage());
    }

    $this->assertTrue($grupoOrigen->clientes()->where('clientes.id', $cliente->id)->exists());
});

it('transferencia falla si el destino tiene prestamo no terminal', function (): void {
    $grupoOrigen = Grupo::factory()->create();
    $grupoDestino = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupoOrigen->asesor_id]);

    $this->service->addMember($grupoOrigen, $cliente);
    $this->newLoan($grupoDestino, 'aprobado');

    $this->expectException(DomainException::class);
    $this->expectExceptionMessage('No se puede agregar integrantes a un grupo con préstamos activos.');

    $this->service->transferMember($grupoOrigen, $grupoDestino, $cliente);
});

it('detecta solo prestamos no terminales', function (): void {
    $grupo = Grupo::factory()->create();
    $prestamoId = $this->newLoan($grupo, 'pendiente');

    foreach (['pendiente', 'observado', 'aprobado', 'firmado', 'activo'] as $estado) {
        DB::table('prestamos')->where('id', $prestamoId)->update(['estado' => $estado]);

        $this->assertTrue($grupo->tienePrestamosNoTerminados(), "{$estado} should block membership changes");
        $this->assertTrue($grupo->tienePrestamosActivos(), "{$estado} should keep the legacy name in sync");
    }

    foreach (['finalizado', 'rechazado', 'cancelado'] as $estado) {
        DB::table('prestamos')->where('id', $prestamoId)->update(['estado' => $estado]);

        $this->assertFalse($grupo->tienePrestamosNoTerminados(), "{$estado} should not block membership changes");
        $this->assertFalse($grupo->tienePrestamosActivos(), "{$estado} should not block membership changes");
    }
});

it('no puede agregar integrante con prestamo no terminal', function (string $estado): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $this->newLoan($grupo, $estado);

    try {
        $this->service->addMember($grupo, $cliente);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('No se puede agregar integrantes a un grupo con préstamos activos.', $exception->getMessage());
    }

    $this->assertSame(0, $grupo->todosLosIntegrantes()->count());
})->with('nonTerminalLoanStates');

it('permite agregar integrante con prestamo terminal', function (string $estado): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $this->newLoan($grupo, $estado);

    $membership = $this->service->addMember($grupo, $cliente);

    $this->assertSame(EstadoRegistro::Activo, $membership->fresh()->estado);
    $this->assertTrue($grupo->clientes()->where('clientes.id', $cliente->id)->exists());
})->with('terminalLoanStates');

it('rechaza agregar dos veces al mismo integrante', function (): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $this->service->addMember($grupo, $cliente);

    try {
        $this->service->addMember($grupo, $cliente);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('El cliente ya pertenece a este grupo.', $exception->getMessage());
    }

    $this->assertSame(1, $grupo->todosLosIntegrantes()->count());
});

it('rechaza retirar un grupo con prestamo no terminal', function (string $estado): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $this->service->addMember($grupo, $cliente);
    $this->newLoan($grupo, $estado);
    $before = GrupoCliente::query()->where('cliente_id', $cliente->id)->firstOrFail()->getRawOriginal();

    try {
        $this->service->retireGroup($grupo);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('No se puede retirar un grupo con préstamos no terminales.', $exception->getMessage());
    }

    $this->assertSame(EstadoRegistro::Activo, $grupo->fresh()->estado);
    $this->assertSame($before, GrupoCliente::query()->where('cliente_id', $cliente->id)->firstOrFail()->getRawOriginal());
})->with('nonTerminalLoanStates');

it('permite retirar un grupo con prestamo terminal', function (string $estado): void {
    $grupo = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $this->service->addMember($grupo, $cliente);
    $this->newLoan($grupo, $estado);

    $this->assertTrue($this->service->retireGroup($grupo));
    $this->assertSame(EstadoRegistro::Inactivo, $grupo->fresh()->estado);
    $this->assertSame(0, $grupo->clientes()->count());
    $this->assertSame(1, $grupo->exIntegrantes()->count());
})->with('terminalLoanStates');

it('retira el grupo cerrando al líder después de los demás integrantes', function (): void {
    $grupo = Grupo::factory()->create();
    $lider = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $miembro = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $this->service->addMember($grupo, $lider, '2026-02-01', GrupoCliente::ROL_LIDER);
    $this->service->addMember($grupo, $miembro, '2026-02-01');

    $this->assertTrue($this->service->retireGroup($grupo));
    $this->assertSame(EstadoRegistro::Inactivo, $grupo->fresh()->estado);
    $this->assertSame(0, $grupo->clientes()->count());
    $this->assertSame(2, $grupo->exIntegrantes()->count());
    $this->assertSame(GrupoCliente::ROL_LIDER, $grupo->exIntegrantes()->where('clientes.id', $lider->id)->firstOrFail()->pivot->rol);
    $this->assertFalse($this->service->retireGroup($grupo->fresh()));
});

it('reasigna el asesor del grupo y sus integrantes actuales sin alterar el historial', function (): void {
    $grupo = Grupo::factory()->create();
    $destino = Grupo::factory()->create();
    $actual = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $anterior = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    // Seed the former membership directly: the group was never retired and
    // reactivated by hand (the retiro is terminal, dominio grupo §2).
    GrupoCliente::factory()->create([
        'grupo_id' => $grupo->id, 'cliente_id' => $anterior->id,
        'fecha_ingreso' => '2026-01-01', 'fecha_salida' => '2026-01-15', 'estado' => EstadoRegistro::Inactivo,
    ]);
    $this->service->addMember($grupo, $actual);
    $asesorAnterior = $anterior->fresh()->asesor_id;

    $this->service->changeAdvisor($grupo, $destino->asesor_id);

    $this->assertSame($destino->asesor_id, $grupo->fresh()->asesor_id);
    $this->assertSame($destino->asesor_id, $actual->fresh()->asesor_id);
    $this->assertSame($asesorAnterior, $anterior->fresh()->asesor_id);
    $this->assertSame(1, $grupo->exIntegrantes()->count());
});

it('rechaza la transferencia hacia un grupo inactivo', function (): void {
    $origen = Grupo::factory()->create();
    $destino = Grupo::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $cliente = Cliente::factory()->create(['asesor_id' => $origen->asesor_id]);
    $this->service->addMember($origen, $cliente);
    $before = GrupoCliente::query()->where('cliente_id', $cliente->id)->firstOrFail()->getRawOriginal();

    try {
        $this->service->transferMember($origen, $destino, $cliente);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('No se puede transferir integrantes a un grupo inactivo.', $exception->getMessage());
    }

    $this->assertSame($before, GrupoCliente::query()->where('cliente_id', $cliente->id)->firstOrFail()->getRawOriginal());
});

it('rechaza la transferencia desde un grupo inactivo', function (): void {
    $origen = Grupo::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $destino = Grupo::factory()->create();
    $cliente = Cliente::factory()->create(['asesor_id' => $origen->asesor_id]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $origen->id, 'cliente_id' => $cliente->id]);
    $before = $membership->fresh()->getRawOriginal();

    try {
        $this->service->transferMember($origen, $destino, $cliente);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('No se puede transferir integrantes de un grupo inactivo.', $exception->getMessage());
    }

    $this->assertSame($before, $membership->fresh()->getRawOriginal());
    $this->assertSame(0, $destino->todosLosIntegrantes()->count());
});

it('rechaza el alta de un integrante en un grupo inactivo', function (): void {
    $grupo = Grupo::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);

    try {
        $this->service->addMember($grupo, $cliente);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('No se puede modificar la composición de un grupo inactivo.', $exception->getMessage());
    }

    $this->assertSame(0, $grupo->todosLosIntegrantes()->count());
});

it('rechaza la baja de un integrante en un grupo inactivo', function (): void {
    $grupo = Grupo::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $cliente = Cliente::factory()->create(['asesor_id' => $grupo->asesor_id]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $grupo->id, 'cliente_id' => $cliente->id]);
    $before = $membership->fresh()->getRawOriginal();

    try {
        $this->service->removeMember($grupo, $cliente);
        $this->fail('Expected a DomainException.');
    } catch (DomainException $exception) {
        $this->assertSame('No se puede modificar la composición de un grupo inactivo.', $exception->getMessage());
    }

    $this->assertSame($before, $membership->fresh()->getRawOriginal());
});
