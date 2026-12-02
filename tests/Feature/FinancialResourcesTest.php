<?php

use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\PagoResource\Pages\CreatePago;
use App\Filament\Dashboard\Resources\PagoResource\Pages\ListPagos;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\CuotaIndividual;
use App\Models\Grupo;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\Participacion;
use App\Models\Persona;
use App\Models\Prestamo;
use App\Models\User;
use App\Services\PagoService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
        $user = User::factory()->create(['email' => "cartera{$sufijo}@example.test"]);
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

    $this->crearSuperAdmin = function (): User {
        $user = User::factory()->create(['email' => 'super.finanzas@example.test']);
        $user->assignRole('super_admin');

        return $user;
    };

    $this->crearOperador = function (): User {
        $user = User::factory()->create(['email' => 'operaciones.finanzas@example.test']);
        $user->assignRole('Jefe de operaciones');

        return $user;
    };
});

it('lista prestamos grupales e individuales con los montos y el estado del esquema nuevo', function (): void {
    $cartera = ($this->crearCartera)('Propia');
    $admin = ($this->crearSuperAdmin)();

    $grupal = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $cartera['grupo']->id,
        'asesor_id' => $cartera['asesor']->id,
        'monto_solicitado' => '1500.00',
        'monto_aprobado' => '1200.00',
    ]);

    $individual = Prestamo::factory()->individual()->activo()->create([
        'cliente_id' => $cartera['cliente']->id,
        'asesor_id' => $cartera['asesor']->id,
        'monto_solicitado' => '800.00',
        'monto_aprobado' => '800.00',
        'monto_final' => '800.00',
    ]);

    $this->actingAs($admin)
        ->get(route('filament.dashboard.resources.prestamos.index'))
        ->assertOk()
        ->assertSeeText('Grupo Propia')
        ->assertSeeText('ClientePropia Cartera')
        ->assertSeeText('1.200,00')
        ->assertSeeText('800,00')
        ->assertSeeText('Aprobado')
        ->assertSeeText('Activo');

    $this->actingAs($admin)
        ->get(route('filament.dashboard.resources.prestamos.view', $grupal))
        ->assertOk()
        ->assertSeeText('Monto aprobado')
        ->assertSeeText('1.200,00');

    expect($individual->estado->value)->toBe('activo');
});

it('limita la lista y el detalle a la cartera del asesor y falla cerrado sin perfil', function (): void {
    $propia = ($this->crearCartera)('Propia');
    $ajena = ($this->crearCartera)('Ajena');

    $prestamoAjeno = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $ajena['grupo']->id,
        'asesor_id' => $ajena['asesor']->id,
    ]);

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.prestamos.index'))
        ->assertOk()
        ->assertDontSeeText('Grupo Ajena');

    // The resource route binding uses the portfolio query, so a foreign loan is
    // not even resolvable: the panel reports 404 instead of leaking ownership.
    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.prestamos.view', $prestamoAjeno))
        ->assertNotFound();

    $sinPerfil = User::factory()->create(['email' => 'sin.perfil@example.test']);
    $sinPerfil->assignRole('Asesor');

    $this->actingAs($sinPerfil)
        ->get(route('filament.dashboard.resources.prestamos.index'))
        ->assertForbidden();
});

it('no hereda la cartera del grupo cuando el prestamo tiene otro asesor', function (): void {
    $propia = ($this->crearCartera)('Propia');
    $ajena = ($this->crearCartera)('Ajena');

    $prestamo = Prestamo::factory()->aprobado()->create([
        'grupo_id' => $propia['grupo']->id,
        'asesor_id' => $ajena['asesor']->id,
    ]);

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.prestamos.index'))
        ->assertOk()
        ->assertDontSeeText('Grupo Propia');

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.prestamos.view', $prestamo))
        ->assertNotFound();
});

it('registra un pago desde la pagina Filament solo a traves de PagoService', function (): void {
    $operador = ($this->crearOperador)();
    $cartera = ($this->crearCartera)('Cobro');

    $prestamo = Prestamo::factory()->activo()->create([
        'grupo_id' => $cartera['grupo']->id,
        'asesor_id' => $cartera['asesor']->id,
    ]);

    $participacion = Participacion::factory()->create([
        'prestamo_id' => $prestamo->id,
        'cliente_id' => $cartera['cliente']->id,
    ]);

    $cuota = CuotaIndividual::factory()->create([
        'participacion_id' => $participacion->id,
        'monto_capital' => '100.00',
        'monto_interes' => '10.00',
    ]);

    Livewire::actingAs($operador)
        ->test(CreatePago::class)
        ->fillForm([
            'prestamo_id' => $prestamo->id,
            'monto' => '110.00',
            'metodo' => 'efectivo',
            'codigo_operacion' => 'UI-001',
            'detalles' => [[
                'cuota_individual_id' => $cuota->id,
                'monto_capital' => '100.00',
                'monto_interes' => '10.00',
                'monto_mora' => '0.00',
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('pagos', [
        'prestamo_id' => $prestamo->id,
        'monto' => '110.00',
        'metodo' => 'efectivo',
        'codigo_operacion' => 'UI-001',
        'estado' => 'registrado',
    ]);

    $pago = Pago::query()->where('prestamo_id', $prestamo->id)->firstOrFail();

    expect($pago->detalles)->toHaveCount(1)
        ->and($pago->detalles->first()->cuota_individual_id)->toBe($cuota->id)
        ->and($cuota->fresh()->estado->value)->toBe('pagada');

    $this->assertDatabaseCount('movimiento_financiero', 1);
    $this->assertDatabaseHas('movimiento_financiero', [
        'tipo' => 'ingreso',
        'monto' => '110.00',
        'referencia_tipo' => 'pago',
        'referencia_id' => $pago->id,
    ]);
});

it('anula un pago desde la accion de la lista y registra la reversion', function (): void {
    $operador = ($this->crearOperador)();
    $cartera = ($this->crearCartera)('Anulacion');

    $prestamo = Prestamo::factory()->activo()->create([
        'grupo_id' => $cartera['grupo']->id,
        'asesor_id' => $cartera['asesor']->id,
    ]);

    $participacion = Participacion::factory()->create([
        'prestamo_id' => $prestamo->id,
        'cliente_id' => $cartera['cliente']->id,
    ]);

    $cuota = CuotaIndividual::factory()->create([
        'participacion_id' => $participacion->id,
        'monto_capital' => '100.00',
        'monto_interes' => '10.00',
    ]);

    $pago = app(PagoService::class)->registrar(
        $prestamo,
        $operador,
        '110.00',
        [[
            'cuota_individual_id' => $cuota->id,
            'monto_capital' => '100.00',
            'monto_interes' => '10.00',
            'monto_mora' => '0.00',
        ]],
    );

    Livewire::actingAs($operador)
        ->test(ListPagos::class)
        ->callTableAction('anular', $pago, data: ['motivo' => 'Comprobante duplicado'])
        ->assertHasNoTableActionErrors();

    expect($pago->fresh()->estado->value)->toBe('anulado')
        ->and($cuota->fresh()->estado->value)->toBe('pendiente');

    $this->assertDatabaseHas('movimiento_financiero', [
        'tipo' => 'egreso',
        'concepto' => 'Reversión: Comprobante duplicado',
        'referencia_tipo' => 'reversion_pago',
        'referencia_id' => $pago->id,
    ]);
});

it('expone los movimientos financieros como solo lectura y solo para supervisores', function (): void {
    $admin = ($this->crearSuperAdmin)();
    $asesor = ($this->crearCartera)('Movimiento');

    $movimiento = MovimientoFinanciero::create([
        'tipo' => 'ingreso',
        'concepto' => 'Cobro de prueba de cartera',
        'monto' => '50.00',
        'fecha' => now(),
        'referencia_tipo' => 'pago',
        'referencia_id' => 1,
        'creado_por_id' => $admin->id,
        'estado' => 'registrado',
    ]);

    $this->actingAs($admin)
        ->get(route('filament.dashboard.resources.movimiento-financieros.index'))
        ->assertOk()
        ->assertSeeText('Cobro de prueba de cartera');

    $this->actingAs($asesor['user'])
        ->get(route('filament.dashboard.resources.movimiento-financieros.index'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get('/dashboard/movimiento-financieros/create')
        ->assertNotFound();
});

it('muestra el tablero seguro sin consultas financieras manuales', function (): void {
    $admin = ($this->crearSuperAdmin)();
    $asesor = ($this->crearCartera)('Tablero');

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertSeeText('Bienvenido')
        ->assertSeeText('Préstamos')
        ->assertSeeText('Movimientos');

    $this->actingAs($asesor['user'])
        ->get('/dashboard')
        ->assertOk()
        ->assertSeeText('Bienvenido')
        ->assertDontSeeText('Ingresos y egresos registrados por los servicios.');
});

it('retira las rutas de escritura y los recursos antiguos de ingresos y egresos', function (): void {
    $admin = ($this->crearSuperAdmin)();

    foreach ([
        '/dashboard/prestamos/create',
        '/dashboard/pagos/1/editar',
        '/dashboard/ingresos',
        '/dashboard/egresos',
    ] as $uri) {
        $this->actingAs($admin)->get($uri)->assertNotFound();
    }
});
