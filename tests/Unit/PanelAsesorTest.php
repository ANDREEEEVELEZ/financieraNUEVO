<?php

use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\CuotaIndividual;
use App\Models\DetallePago;
use App\Models\Grupo;
use App\Models\Mora;
use App\Models\Pago;
use App\Models\Participacion;
use App\Models\Prestamo;
use App\Models\ProductoFinanciero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);

    $this->user = User::factory()->create();
    $this->user->assignRole('Asesor');

    $this->asesor = Asesor::factory()->create([
        'user_id' => $this->user->id,
        'estado' => 'activo',
    ]);

    $this->cliente = Cliente::factory()->create([
        'asesor_id' => $this->asesor->id,
    ]);

    $this->grupo = Grupo::factory()->create([
        'nombre' => 'Grupo Estrella',
        'asesor_id' => $this->asesor->id,
        'fecha_registro' => now()->toDateString(),
    ]);

    $this->grupo->clientes()->attach($this->cliente->id, [
        'fecha_ingreso' => now()->toDateString(),
        'rol' => 'miembro',
        'estado' => 'activo',
    ]);

    $producto = ProductoFinanciero::create([
        'codigo' => 'GRP-PANEL',
        'nombre' => 'Credito grupal de panel',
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

    $this->prestamo = Prestamo::factory()->create([
        'producto_financiero_id' => $producto->id,
        'tipo' => 'grupal',
        'grupo_id' => $this->grupo->id,
        'cliente_id' => null,
        'asesor_id' => $this->asesor->id,
        'estado' => 'aprobado',
        'fecha_aprobacion' => now()->toDateString(),
    ]);

    $this->participacion = Participacion::create([
        'prestamo_id' => $this->prestamo->id,
        'cliente_id' => $this->cliente->id,
        'monto_participacion' => '300.00',
        'estado' => 'activa',
    ]);

    $this->cuota = CuotaIndividual::factory()->create([
        'participacion_id' => $this->participacion->id,
        'numero_cuota' => 1,
        'fecha_vencimiento' => now()->addWeek()->toDateString(),
        'monto_capital' => '300.00',
        'monto_interes' => '50.00',
        'estado' => 'pendiente',
    ]);

    $this->pago = Pago::factory()->create([
        'prestamo_id' => $this->prestamo->id,
        'monto' => '100.00',
        'metodo' => 'efectivo',
        'estado' => 'registrado',
        'fecha_pago' => now(),
        'registrado_por_id' => $this->user->id,
    ]);

    DetallePago::create([
        'pago_id' => $this->pago->id,
        'cuota_individual_id' => $this->cuota->id,
        'monto_capital' => '80.00',
        'monto_interes' => '20.00',
        'monto_mora' => '0.00',
        'estado' => 'activo',
    ]);

    $this->mora = Mora::factory()->create([
        'cuota_individual_id' => $this->cuota->id,
        'dias_atraso' => 5,
        'monto_mora' => '25.00',
        'fecha_calculo' => now()->toDateString(),
        'estado' => 'pendiente',
    ]);
});

it('muestra el grupo y el cliente del prestamo en el panel del asesor', function (): void {
    $this->actingAs($this->user)
        ->get(route('filament.dashboard.pages.asesor-page'))
        ->assertOk()
        ->assertSeeText('Grupo Estrella')
        ->assertSeeText($this->cliente->persona->nombre);
});

it('muestra el total de capital e interes del prestamo en el panel del asesor', function (): void {
    $this->actingAs($this->user)
        ->get(route('filament.dashboard.pages.asesor-page'))
        ->assertOk()
        ->assertSeeText('350.00');
});

it('muestra el saldo de capital pendiente despues de los pagos', function (): void {
    $this->actingAs($this->user)
        ->get(route('filament.dashboard.pages.asesor-page'))
        ->assertOk()
        ->assertSeeText('220.00');
});

it('muestra el monto de los pagos registrados en el panel del asesor', function (): void {
    $this->actingAs($this->user)
        ->get(route('filament.dashboard.pages.asesor-page'))
        ->assertOk()
        ->assertSeeText('100.00');
});

it('muestra el monto y el estado de la mora registrada en el panel del asesor', function (): void {
    $this->actingAs($this->user)
        ->get(route('filament.dashboard.pages.asesor-page'))
        ->assertOk()
        ->assertSeeText('25.00')
        ->assertSeeText('Pendiente');
});

it('does not subtract payments of forgiven debt from another outstanding installment', function () {
    $this->cuota->update(['estado' => 'cancelada']);
    CuotaIndividual::factory()->create([
        'participacion_id' => $this->participacion->id,
        'numero_cuota' => 2, 'monto_capital' => '100.00', 'monto_interes' => '10.00',
    ]);
    $this->actingAs($this->user);
    request()->setUserResolver(fn () => $this->user);

    $data = app(\App\Filament\Dashboard\Pages\AsesorPage::class)->getViewData();

    expect($data['prestamos']->first()->saldo_capital)->toBe('100.00')
        ->and($data['prestamos']->first()->saldo_interes)->toBe('10.00');
});

it('shows remaining late fees after partial collection instead of the full accrual snapshot', function () {
    $payment = Pago::factory()->create(['prestamo_id' => $this->prestamo->id, 'monto' => '10.00']);
    DetallePago::create([
        'pago_id' => $payment->id, 'cuota_individual_id' => $this->cuota->id,
        'monto_mora' => '10.00', 'estado' => 'activo',
    ]);
    $this->mora->update(['estado' => 'parcialmente_pagada']);
    $this->actingAs($this->user);
    request()->setUserResolver(fn () => $this->user);

    $data = app(\App\Filament\Dashboard\Pages\AsesorPage::class)->getViewData();

    expect($data['prestamos']->first()->mora_pendiente)->toBe('15.00')
        ->and($data['totalMora'])->toBe('15.00');
});
