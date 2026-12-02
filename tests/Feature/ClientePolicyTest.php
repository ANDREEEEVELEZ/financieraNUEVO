<?php

use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    foreach (['super_admin', 'Asesor', 'Jefe de operaciones', 'Jefe de creditos'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('allows super_admin and Jefe de creditos to create and edit any client', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $jefeCreditos = User::factory()->create();
    $jefeCreditos->assignRole('Jefe de creditos');
    $cliente = Cliente::factory()->create();

    foreach ([$admin, $jefeCreditos] as $writer) {
        expect(Gate::forUser($writer)->allows('create', Cliente::class))->toBeTrue()
            ->and(Gate::forUser($writer)->allows('update', $cliente))->toBeTrue();
    }
});

it('denies create and update to Jefe de operaciones', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Jefe de operaciones');
    $cliente = Cliente::factory()->create();

    expect(Gate::forUser($user)->allows('create', Cliente::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('update', $cliente))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewAny', Cliente::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $cliente))->toBeTrue();
});

it('lets an advisor create and edit only their own portfolio', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $ownAsesor = Asesor::factory()->create(['user_id' => $user->id]);
    $own = Cliente::factory()->create(['asesor_id' => $ownAsesor->id]);
    $other = Cliente::factory()->create();

    expect(Gate::forUser($user)->allows('create', Cliente::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $own))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $other))->toBeFalse();
});

it('fails closed for an advisor without a profile and for inactive accounts', function (): void {
    $advisorWithoutProfile = User::factory()->create();
    $advisorWithoutProfile->assignRole('Asesor');
    $inactiveAdvisor = User::factory()->create(['active' => false]);
    $inactiveAdvisor->assignRole('Asesor');
    $inactiveAdvisor->asesor = Asesor::factory()->create(['user_id' => $inactiveAdvisor->id]);
    $inactiveJefe = User::factory()->create(['active' => false]);
    $inactiveJefe->assignRole('Jefe de creditos');
    $cliente = Cliente::factory()->create();

    foreach ([$advisorWithoutProfile, $inactiveAdvisor, $inactiveJefe] as $writer) {
        expect(Gate::forUser($writer)->allows('create', Cliente::class))->toBeFalse()
            ->and(Gate::forUser($writer)->allows('update', $cliente))->toBeFalse();
    }
});

it('allows only JC, JO and super_admin to change eligibility', function (string $role, bool $allowed): void {
    $user = User::factory()->create();
    if ($role !== 'sin rol') {
        $user->assignRole($role);
    }
    $cliente = Cliente::factory()->create();

    expect(Gate::forUser($user)->allows('cambiarElegibilidad', $cliente))->toBe($allowed);
})->with([
    ['super_admin', true],
    ['Jefe de creditos', true],
    ['Jefe de operaciones', true],
    ['Asesor', false],
    ['sin rol', false],
]);

it('never allows physical deletion of a client', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $cliente = Cliente::factory()->create();

    foreach (['delete', 'deleteAny', 'forceDelete', 'restore'] as $ability) {
        expect(Gate::forUser($admin)->allows($ability, $cliente))->toBeFalse();
    }
});
