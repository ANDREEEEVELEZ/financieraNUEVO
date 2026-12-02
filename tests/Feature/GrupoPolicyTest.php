<?php

use App\Models\Asesor;
use App\Models\Grupo;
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

it('allows super_admin and Jefe de creditos to create and edit any group', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $jefeCreditos = User::factory()->create();
    $jefeCreditos->assignRole('Jefe de creditos');
    $grupo = Grupo::factory()->create();

    foreach ([$admin, $jefeCreditos] as $writer) {
        expect(Gate::forUser($writer)->allows('create', Grupo::class))->toBeTrue()
            ->and(Gate::forUser($writer)->allows('update', $grupo))->toBeTrue();
    }
});

it('denies create and update to Jefe de operaciones', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Jefe de operaciones');
    $grupo = Grupo::factory()->create();

    expect(Gate::forUser($user)->allows('create', Grupo::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('update', $grupo))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewAny', Grupo::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $grupo))->toBeTrue();
});

it('lets an advisor create and edit only their own groups', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $ownAsesor = Asesor::factory()->create(['user_id' => $user->id]);
    $own = Grupo::factory()->create(['asesor_id' => $ownAsesor->id]);
    $other = Grupo::factory()->create();

    expect(Gate::forUser($user)->allows('create', Grupo::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $own))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $other))->toBeFalse();
});

it('fails closed for an advisor without a profile and for inactive accounts', function (): void {
    $advisorWithoutProfile = User::factory()->create();
    $advisorWithoutProfile->assignRole('Asesor');
    $inactiveJefe = User::factory()->create(['active' => false]);
    $inactiveJefe->assignRole('Jefe de creditos');
    $grupo = Grupo::factory()->create();

    foreach ([$advisorWithoutProfile, $inactiveJefe] as $writer) {
        expect(Gate::forUser($writer)->allows('create', Grupo::class))->toBeFalse()
            ->and(Gate::forUser($writer)->allows('update', $grupo))->toBeFalse();
    }
});

it('never allows physical deletion of a group', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $grupo = Grupo::factory()->create();

    foreach (['delete', 'deleteAny', 'forceDelete', 'restore'] as $ability) {
        expect(Gate::forUser($admin)->allows($ability, $grupo))->toBeFalse();
    }
});
