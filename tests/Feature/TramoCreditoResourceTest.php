<?php

use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\TramoCreditoResource\Pages\CreateTramoCredito;
use App\Filament\Dashboard\Resources\TramoCreditoResource\Pages\EditTramoCredito;
use App\Filament\Dashboard\Resources\TramoCreditoResource\Pages\ListTramoCreditos;
use App\Models\TramoCredito;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    foreach (['super_admin', 'Jefe de creditos', 'Jefe de operaciones', 'Asesor'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
});

it('creates and edits a tramo as super_admin', function (): void {
    Livewire::actingAs($this->admin)->test(CreateTramoCredito::class)
        ->fillForm([
            'ciclo' => 6,
            'monto_min' => '400.00',
            'monto_max' => '1000.00',
            'max_atraso_cuota_dias' => 3,
            'max_atraso_total_dias' => 15,
            'requiere_pago_integro' => true,
            'estado' => EstadoRegistro::Activo->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tramo = TramoCredito::query()->where('ciclo', 6)->firstOrFail();
    expect($tramo->monto_min)->toBe('400.00')
        ->and($tramo->monto_max)->toBe('1000.00')
        ->and($tramo->requiere_pago_integro)->toBeTrue();

    Livewire::actingAs($this->admin)->test(EditTramoCredito::class, ['record' => $tramo->getRouteKey()])
        ->fillForm(['monto_max' => '1200.00'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tramo->fresh()->monto_max)->toBe('1200.00');
});

it('rejects an inverted amount range in the schema', function (): void {
    Livewire::actingAs($this->admin)->test(CreateTramoCredito::class)
        ->fillForm([
            'ciclo' => 7,
            'monto_min' => '900.00',
            'monto_max' => '400.00',
        ])
        ->call('create')
        ->assertHasFormErrors(['monto_max']);

    expect(TramoCredito::query()->where('ciclo', 7)->exists())->toBeFalse();
});

it('retires a tramo without deleting the row', function (): void {
    $tramo = TramoCredito::factory()->create(['ciclo' => 8]);

    $tramo->delete();

    expect(TramoCredito::query()->whereKey($tramo->id)->exists())->toBeTrue()
        ->and($tramo->fresh()->estado)->toBe(EstadoRegistro::Inactivo);
});

it('inactivates and reactivates a tramo from the table without removing the row', function (): void {
    $tramo = TramoCredito::factory()->create(['ciclo' => 9, 'estado' => EstadoRegistro::Activo->value]);

    Livewire::actingAs($this->admin)->test(ListTramoCreditos::class)
        ->callTableAction('inactivar', $tramo)
        ->assertHasNoTableActionErrors();

    expect($tramo->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and(TramoCredito::query()->whereKey($tramo->id)->exists())->toBeTrue();

    Livewire::actingAs($this->admin)->test(ListTramoCreditos::class)
        ->callTableAction('activar', $tramo->fresh())
        ->assertHasNoTableActionErrors();

    expect($tramo->fresh()->estado)->toBe(EstadoRegistro::Activo);
});

it('denies Jefe de creditos access to tramo administration', function (): void {
    $jefe = User::factory()->create();
    $jefe->assignRole('Jefe de creditos');

    $this->actingAs($jefe)
        ->get(route('filament.dashboard.resources.tramo-creditos.index'))
        ->assertForbidden();
});
