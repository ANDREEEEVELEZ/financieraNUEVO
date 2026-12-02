<?php

use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\CuotaIndividual;
use App\Models\Grupo;
use App\Models\Mora;
use App\Models\Participacion;
use App\Models\Prestamo;
use App\Models\ProductoFinanciero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('does not issue an empty contract before a contractual schedule has been defined', function (): void {
    $operator = User::factory()->create();
    $operator->assignRole(Role::findOrCreate('Jefe de operaciones', 'web'));
    $loan = Prestamo::factory()->aprobado()->create();

    $this->actingAs($operator)->get(route('contratos.prestamos.imprimir', ['prestamo' => $loan]))->assertUnprocessable();
});

beforeEach(function (): void {
    foreach (['super_admin', 'Asesor', 'Jefe de operaciones', 'Jefe de creditos'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }

    $this->crearCartera = function (): array {
        $user = User::factory()->create();
        $user->assignRole('Asesor');

        $asesor = Asesor::factory()->create([
            'user_id' => $user->id,
            'estado' => 'activo',
        ]);

        $cliente = Cliente::factory()->create([
            'asesor_id' => $asesor->id,
        ]);

        $grupo = Grupo::factory()->create([
            'nombre' => 'Grupo Contrato',
            'asesor_id' => $asesor->id,
            'fecha_registro' => now()->toDateString(),
        ]);

        $producto = ProductoFinanciero::create([
            'codigo' => 'GRP-CONTRATO',
            'nombre' => 'Credito grupal de contrato',
            'tipo' => 'grupal',
            'tasa_interes' => '17.000',
            'tasa_mora' => '1.000',
            'frecuencia_pago' => 'semanal',
            'plazo_min_cuotas' => 1,
            'plazo_max_cuotas' => 52,
            'monto_min' => '100.00',
            'monto_max' => '10000.00',
            'integrantes_min' => 1,
            'integrantes_max' => 10,
            'max_prestamos_activos_por_cliente' => 1,
            'vigencia_desde' => now()->toDateString(),
            'periodo_tasa_interes' => 'semanal',
            'estado' => 'activo',
        ]);

        $prestamo = Prestamo::factory()->create([
            'producto_financiero_id' => $producto->id,
            'tipo' => 'grupal',
            'grupo_id' => $grupo->id,
            'cliente_id' => null,
            'asesor_id' => $asesor->id,
            'estado' => 'aprobado',
            'fecha_aprobacion' => now()->toDateString(),
        ]);

        $participacion = Participacion::create([
            'prestamo_id' => $prestamo->id,
            'cliente_id' => $cliente->id,
            'monto_participacion' => '300.00',
            'estado' => 'activa',
        ]);

        $cuota = CuotaIndividual::factory()->create([
            'participacion_id' => $participacion->id,
            'numero_cuota' => 1,
            'fecha_vencimiento' => now()->subWeek()->toDateString(),
            'monto_capital' => '300.00',
            'monto_interes' => '50.00',
            'estado' => 'vencida',
        ]);

        $mora = Mora::factory()->create([
            'cuota_individual_id' => $cuota->id,
            'dias_atraso' => 4,
            'monto_mora' => '12.34',
            'fecha_calculo' => now()->toDateString(),
            'estado' => 'pendiente',
        ]);

        return compact('user', 'asesor', 'cliente', 'grupo', 'prestamo', 'participacion', 'cuota', 'mora');
    };
});

it('redirige al login cuando se solicita un contrato sin autenticacion', function (): void {
    $cartera = ($this->crearCartera)();

    $this->get(route('contratos.prestamos.imprimir', $cartera['prestamo']))
        ->assertRedirect();
});

it('permite al asesor descargar el contrato de un prestamo de su cartera', function (): void {
    $cartera = ($this->crearCartera)();

    $this->actingAs($cartera['user'])
        ->get(route('contratos.prestamos.imprimir', $cartera['prestamo']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('niega el contrato a un asesor ajeno a la cartera del prestamo', function (): void {
    $cartera = ($this->crearCartera)();

    $otroUsuario = User::factory()->create();
    $otroUsuario->assignRole('Asesor');
    Asesor::factory()->create([
        'user_id' => $otroUsuario->id,
        'estado' => 'activo',
    ]);

    $this->actingAs($otroUsuario)
        ->get(route('contratos.prestamos.imprimir', $cartera['prestamo']))
        ->assertForbidden();
});

it('rechaza la url antigua de contratos por grupo', function (): void {
    $cartera = ($this->crearCartera)();

    $this->actingAs($cartera['user'])
        ->get('/contratos/grupo/'.$cartera['grupo']->id)
        ->assertNotFound();
});

it('retira las rutas de depuracion y autenticacion forzada', function (): void {
    foreach ([
        '/force-auth/asesor@example.com',
        '/fix-routes',
        '/generar-esquema',
        '/auth-check',
        '/check-filament',
        '/force-logout',
        '/logout',
    ] as $uri) {
        $this->get($uri)->assertNotFound();
    }
});

it('bloquea la pagina y las rutas del asistente retirado', function (): void {
    $usuario = User::factory()->create();
    $usuario->assignRole('super_admin');

    $this->actingAs($usuario)
        ->get(route('filament.dashboard.pages.asistente-virtual'))
        ->assertForbidden();

    $this->get('/generar-esquema')->assertNotFound();
});

it('protege los reportes pdf de pagos y moras con autenticacion', function (): void {
    $this->get(route('pagos.exportar.pdf'))->assertRedirect();
    $this->get(route('moras.exportar.pdf'))->assertRedirect();
});

it('niega los reportes pdf cuando el asesor no tiene perfil asociado', function (): void {
    $usuarioSinPerfil = User::factory()->create();
    $usuarioSinPerfil->assignRole('Asesor');

    $this->actingAs($usuarioSinPerfil)
        ->get(route('pagos.exportar.pdf'))
        ->assertForbidden();

    $this->actingAs($usuarioSinPerfil)
        ->get(route('moras.exportar.pdf'))
        ->assertForbidden();
});

it('muestra la mora persistida sin escribir durante la consulta get', function (): void {
    $cartera = ($this->crearCartera)();

    $supervisor = User::factory()->create();
    $supervisor->assignRole('super_admin');

    $moronAntes = Mora::query()->orderBy('id')->get(['id', 'dias_atraso', 'monto_mora', 'estado']);

    $this->actingAs($supervisor)
        ->get(route('filament.dashboard.pages.moras'))
        ->assertOk()
        ->assertSeeText('12.34');

    $moronDespues = Mora::query()->orderBy('id')->get(['id', 'dias_atraso', 'monto_mora', 'estado']);

    expect($moronDespues->toArray())->toBe($moronAntes->toArray());
});
