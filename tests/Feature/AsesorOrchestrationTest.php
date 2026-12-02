<?php

use App\Enums\EstadoPrestamo;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\AsesorResource\Pages\CreateAsesor;
use App\Filament\Dashboard\Resources\AsesorResource\Pages\EditAsesor;
use App\Models\Asesor;
use App\Models\Grupo;
use App\Models\Persona;
use App\Models\Prestamo;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('restores the advisor role and panel access when activating from edit', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create(['active' => false]);
    $advisor = Asesor::factory()->create(['user_id' => $user->id, 'estado' => EstadoRegistro::Inactivo]);

    Livewire::actingAs($admin)->test(EditAsesor::class, ['record' => $advisor->getRouteKey()])->callAction('activar');

    expect($advisor->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($user->fresh()->active)->toBeTrue()
        ->and($user->fresh()->hasRole('Asesor'))->toBeTrue()
        ->and($user->fresh()->hasActiveAccess())->toBeTrue();
});

it('rejects advisor account fields longer than their database columns', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $counts = [Persona::count(), User::count(), Asesor::count()];

    Livewire::actingAs($admin)->test(CreateAsesor::class)
        ->fillForm([
            'persona' => [
                'dni' => '12345678', 'nombre' => 'Ada', 'apellidos' => 'Lovelace',
                'sexo' => 'Femenino', 'fecha_nacimiento' => '1990-01-01',
                'celular' => '987654321', 'correo' => 'ada@example.test',
                'direccion' => 'Calle Uno 123', 'distrito' => 'Sullana', 'estado_civil' => 'Soltero',
            ],
            'user' => [
                'name' => str_repeat('a', 256),
                'email' => str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61).'.com',
            ],
            'codigo_asesor' => 'ASR-0001', 'fecha_ingreso' => '2026-01-15',
        ])
        ->call('create')
        ->assertHasFormErrors(['user.name' => 'max', 'user.email' => 'max']);

    expect([Persona::count(), User::count(), Asesor::count()])->toBe($counts);
});

it('preserves advisor identity while editing and changing access', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create(['active' => true]);
    $user->assignRole('Asesor');
    $persona = Persona::factory()->create();
    $asesor = Asesor::factory()->create([
        'persona_id' => $persona->id, 'user_id' => $user->id, 'estado' => EstadoRegistro::Activo,
    ]);

    $page = Livewire::actingAs($admin)->test(EditAsesor::class, ['record' => $asesor->getRouteKey()]);
    $page->fillForm([
        'persona' => ['celular' => '987654321', 'correo' => 'persona.edit@example.test', 'direccion' => 'Calle Dos', 'distrito' => 'Sullana', 'estado_civil' => 'Soltero'],
        'user' => ['email' => 'account.edit@example.test'],
    ])->call('save')->assertHasNoFormErrors();

    expect($persona->fresh()->correo)->toBe('persona.edit@example.test')
        ->and($user->fresh()->email)->toBe('account.edit@example.test')
        ->and($asesor->fresh()->persona_id)->toBe($persona->id)
        ->and($asesor->fresh()->user_id)->toBe($user->id);

    Livewire::actingAs($admin)->test(EditAsesor::class, ['record' => $asesor->getRouteKey()])->callAction('inactivar');
    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($user->fresh()->active)->toBeFalse()
        ->and($user->fresh()->hasActiveAccess())->toBeFalse();

    Livewire::actingAs($admin)->test(EditAsesor::class, ['record' => $asesor->getRouteKey()])->callAction('activar');
    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($user->fresh()->active)->toBeTrue()
        ->and($user->fresh()->hasRole('Asesor'))->toBeTrue();
});

it('keeps advisor access active when assigned groups prevent retirement', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create(['active' => true]);
    $asesor = Asesor::factory()->create(['user_id' => $user->id, 'estado' => EstadoRegistro::Activo]);
    Grupo::factory()->create(['asesor_id' => $asesor->id]);

    Livewire::actingAs($admin)->test(EditAsesor::class, ['record' => $asesor->getRouteKey()])
        ->callAction('inactivar');

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($user->fresh()->active)->toBeTrue()
        ->and($asesor->fresh()->grupos()->count())->toBe(1);
});

it('keeps advisor access active when non-terminal loans prevent retirement', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $user = User::factory()->create(['active' => true]);
    $asesor = Asesor::factory()->create(['user_id' => $user->id, 'estado' => EstadoRegistro::Activo]);
    Prestamo::factory()->create(['asesor_id' => $asesor->id, 'estado' => EstadoPrestamo::Activo->value]);

    Livewire::actingAs($admin)->test(EditAsesor::class, ['record' => $asesor->getRouteKey()])
        ->callAction('inactivar');

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($user->fresh()->active)->toBeTrue()
        ->and($asesor->fresh()->prestamosNoTerminales()->count())->toBe(1);
});
