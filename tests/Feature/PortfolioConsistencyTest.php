<?php

use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\PagoResource;
use App\Filament\Dashboard\Resources\PrestamoResource;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\CuotaIndividual;
use App\Models\Grupo;
use App\Models\Mora;
use App\Models\Pago;
use App\Models\Participacion;
use App\Models\Persona;
use App\Models\Prestamo;
use App\Models\User;
use App\Services\PagoService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));

    foreach (['super_admin', 'Asesor', 'Jefe de operaciones', 'Jefe de creditos'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->crearCartera = function (string $sufijo): array {
        $user = User::factory()->create(['email' => "portfolio.{$sufijo}@example.test"]);
        $user->assignRole('Asesor');

        $asesor = Asesor::factory()->create([
            'persona_id' => Persona::factory()->create()->id,
            'user_id' => $user->id,
            'estado' => EstadoRegistro::Activo->value,
        ]);

        $cliente = Cliente::factory()->create([
            'persona_id' => Persona::factory()->create([
                'nombre' => 'Cliente'.$sufijo,
                'apellidos' => 'Cartera',
            ])->id,
            'asesor_id' => $asesor->id,
            'estado' => EstadoRegistro::Activo->value,
        ]);

        $grupo = Grupo::factory()->create([
            'nombre' => 'Grupo '.$sufijo,
            'asesor_id' => $asesor->id,
            'estado' => EstadoRegistro::Activo->value,
        ]);

        return compact('user', 'asesor', 'cliente', 'grupo');
    };

    $this->crearSupervisor = function (): User {
        $user = User::factory()->create(['email' => 'portfolio.supervisor@example.test']);
        $user->assignRole('super_admin');

        return $user;
    };

    $this->crearCuotaConMora = function (Prestamo $prestamo, Cliente $cliente): array {
        $participacion = Participacion::create([
            'prestamo_id' => $prestamo->id,
            'cliente_id' => $cliente->id,
            'monto_participacion' => '100.00',
            'estado' => 'activa',
        ]);

        $cuota = CuotaIndividual::factory()->create([
            'participacion_id' => $participacion->id,
            'numero_cuota' => 1,
            'fecha_vencimiento' => now()->subWeek()->toDateString(),
            'monto_capital' => '100.00',
            'monto_interes' => '10.00',
            'estado' => 'vencida',
        ]);

        $mora = Mora::factory()->create([
            'cuota_individual_id' => $cuota->id,
            'dias_atraso' => 5,
            'monto_mora' => '5.00',
            'fecha_calculo' => now()->toDateString(),
            'estado' => 'pendiente',
        ]);

        return compact('participacion', 'cuota', 'mora');
    };
});

it('keeps direct portfolio ownership when the group was reassigned', function (): void {
    $propia = ($this->crearCartera)('Directa');
    $ajena = ($this->crearCartera)('Reasignada');

    $prestamo = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $ajena['grupo']->id,
        'asesor_id' => $propia['asesor']->id,
    ]);

    expect(Prestamo::query()->visiblePorUsuario($propia['user'])->whereKey($prestamo->id)->exists())->toBeTrue()
        ->and(Prestamo::query()->visiblePorUsuario($ajena['user'])->whereKey($prestamo->id)->exists())->toBeFalse()
        ->and(Gate::forUser($propia['user'])->allows('view', $prestamo))->toBeTrue()
        ->and(Gate::forUser($ajena['user'])->allows('view', $prestamo))->toBeFalse();
});

it('falls back to group ownership only when the loan has no direct advisor', function (): void {
    $propia = ($this->crearCartera)('Respaldo');
    $ajena = ($this->crearCartera)('RespaldoAjeno');

    $respaldo = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $propia['grupo']->id,
        'asesor_id' => null,
    ]);

    $ajeno = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $ajena['grupo']->id,
        'asesor_id' => null,
    ]);

    expect(Prestamo::query()->visiblePorUsuario($propia['user'])->whereKey($respaldo->id)->exists())->toBeTrue()
        ->and(Prestamo::query()->visiblePorUsuario($ajena['user'])->whereKey($respaldo->id)->exists())->toBeFalse()
        ->and(Prestamo::query()->visiblePorUsuario($propia['user'])->whereKey($ajeno->id)->exists())->toBeFalse()
        ->and(Prestamo::query()->visiblePorUsuario($ajena['user'])->whereKey($ajeno->id)->exists())->toBeTrue()
        ->and(Gate::forUser($propia['user'])->allows('view', $respaldo))->toBeTrue()
        ->and(Gate::forUser($propia['user'])->allows('view', $ajeno))->toBeFalse();
});

it('fails closed for unknown roles and advisors without an active profile', function (): void {
    $cartera = ($this->crearCartera)('Cerrado');

    $prestamo = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $cartera['grupo']->id,
        'asesor_id' => $cartera['asesor']->id,
    ]);

    $sinRol = User::factory()->create(['email' => 'portfolio.sin.rol@example.test']);

    $sinPerfil = User::factory()->create(['email' => 'portfolio.sin.perfil@example.test']);
    $sinPerfil->assignRole('Asesor');

    $inactivo = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo->value]);
    $inactivo->user->assignRole('Asesor');

    foreach ([$sinRol, $sinPerfil, $inactivo->user] as $user) {
        expect(Prestamo::query()->visiblePorUsuario($user)->whereKey($prestamo->id)->exists())->toBeFalse()
            ->and(Gate::forUser($user)->allows('view', $prestamo))->toBeFalse();
    }
});

it('denies historical payment, mora and contract access after the group is reassigned', function (): void {
    $propia = ($this->crearCartera)('Historica');
    $nueva = ($this->crearCartera)('HistoricaNueva');
    $supervisor = ($this->crearSupervisor)();

    $prestamo = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $nueva['grupo']->id,
        'asesor_id' => $propia['asesor']->id,
    ]);

    ['cuota' => $cuota] = ($this->crearCuotaConMora)($prestamo, $propia['cliente']);

    $pago = Pago::factory()->create([
        'prestamo_id' => $prestamo->id,
        'registrado_por_id' => $supervisor->id,
    ]);

    expect(Gate::forUser($nueva['user'])->allows('view', $pago))->toBeFalse()
        ->and(Pago::query()->whereHas('prestamo', fn ($query) => $query->visiblePorUsuario($nueva['user']))->whereKey($pago->id)->exists())->toBeFalse()
        ->and(CuotaIndividual::query()->whereHas('participacion.prestamo', fn ($query) => $query->visiblePorUsuario($nueva['user']))->whereKey($cuota->id)->exists())->toBeFalse();

    expect(Gate::forUser($propia['user'])->allows('view', $pago))->toBeTrue()
        ->and(Pago::query()->whereHas('prestamo', fn ($query) => $query->visiblePorUsuario($propia['user']))->whereKey($pago->id)->exists())->toBeTrue();

    $this->actingAs($nueva['user'])
        ->get(route('contratos.prestamos.imprimir', $prestamo))
        ->assertForbidden();

    $this->actingAs($nueva['user'])
        ->get(route('filament.dashboard.pages.asesor-page'))
        ->assertOk()
        ->assertDontSeeText('ClienteHistorica Cartera');

    $this->actingAs($propia['user'])
        ->get(route('contratos.prestamos.imprimir', $prestamo))
        ->assertOk();

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.pages.asesor-page'))
        ->assertOk()
        ->assertSeeText('ClienteHistorica Cartera');
});

it('scopes both filament resources with the same direct-first portfolio rule', function (): void {
    $propia = ($this->crearCartera)('Recursos');
    $nueva = ($this->crearCartera)('RecursosNueva');
    $supervisor = ($this->crearSupervisor)();

    $prestamo = Prestamo::factory()->activo()->create([
        'grupo_id' => $nueva['grupo']->id,
        'asesor_id' => $propia['asesor']->id,
    ]);

    $pago = Pago::factory()->create([
        'prestamo_id' => $prestamo->id,
        'registrado_por_id' => $supervisor->id,
    ]);

    $this->actingAs($propia['user']);
    expect(PrestamoResource::getEloquentQuery()->whereKey($prestamo->id)->exists())->toBeTrue()
        ->and(PagoResource::getEloquentQuery()->whereKey($pago->id)->exists())->toBeTrue();

    $this->actingAs($nueva['user']);
    expect(PrestamoResource::getEloquentQuery()->whereKey($prestamo->id)->exists())->toBeFalse()
        ->and(PagoResource::getEloquentQuery()->whereKey($pago->id)->exists())->toBeFalse();

    $this->actingAs($supervisor);
    expect(PrestamoResource::getEloquentQuery()->whereKey($prestamo->id)->exists())->toBeTrue()
        ->and(PagoResource::getEloquentQuery()->whereKey($pago->id)->exists())->toBeTrue();
});

it('lets the owning advisor browse and collect on their own loan', function (): void {
    $propia = ($this->crearCartera)('Cobro');
    $supervisor = ($this->crearSupervisor)();

    $prestamo = Prestamo::factory()->activo()->create([
        'grupo_id' => $propia['grupo']->id,
        'asesor_id' => $propia['asesor']->id,
    ]);

    ['cuota' => $cuota] = ($this->crearCuotaConMora)($prestamo, $propia['cliente']);

    $this->actingAs($propia['user']);

    expect(PrestamoResource::getEloquentQuery()->whereKey($prestamo->id)->exists())->toBeTrue()
        ->and(PagoResource::prestamoOptions())->toHaveKey($prestamo->id);

    $pago = app(PagoService::class)->registrar(
        $prestamo,
        $propia['user'],
        '105.00',
        [[
            'cuota_individual_id' => $cuota->id,
            'monto_capital' => '100.00',
            'monto_interes' => '0.00',
            'monto_mora' => '5.00',
        ]],
    );

    $this->assertDatabaseHas('pagos', [
        'id' => $pago->id,
        'prestamo_id' => $prestamo->id,
        'monto' => '105.00',
        'registrado_por_id' => $propia['user']->id,
        'estado' => 'registrado',
    ]);

    expect(Gate::forUser($propia['user'])->allows('view', $pago))->toBeTrue()
        ->and(PagoResource::getEloquentQuery()->whereKey($pago->id)->exists())->toBeTrue();

    $this->actingAs($supervisor)
        ->get(route('filament.dashboard.resources.prestamos.view', $prestamo))
        ->assertOk();
});
