<?php

use App\Models\Asesor;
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

it('allows only super_admin to create and edit asesores', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $asesor = Asesor::factory()->create();

    expect(Gate::forUser($admin)->allows('create', Asesor::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $asesor))->toBeTrue();
});

it('denies create and update to advisors and supervisors', function (string $role): void {
    $user = User::factory()->create();
    $user->assignRole($role);
    $asesor = Asesor::factory()->create();

    expect(Gate::forUser($user)->allows('create', Asesor::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('update', $asesor))->toBeFalse();
})->with(['Asesor', 'Jefe de operaciones', 'Jefe de creditos']);

it('denies create and update to an inactive super_admin', function (): void {
    $admin = User::factory()->create(['active' => false]);
    $admin->assignRole('super_admin');
    $asesor = Asesor::factory()->create();

    expect(Gate::forUser($admin)->allows('create', Asesor::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $asesor))->toBeFalse();
});

it('lets an advisor read only their own row', function (): void {
    $own = User::factory()->create();
    $own->assignRole('Asesor');
    $ownAsesor = Asesor::factory()->create(['user_id' => $own->id]);
    $other = Asesor::factory()->create();

    expect(Gate::forUser($own)->allows('view', $ownAsesor))->toBeTrue()
        ->and(Gate::forUser($own)->allows('view', $other))->toBeFalse()
        ->and(Gate::forUser($own)->allows('viewAny', Asesor::class))->toBeTrue();
});

it('lets supervisors read every advisor row', function (string $role): void {
    $supervisor = User::factory()->create();
    $supervisor->assignRole($role);
    $asesor = Asesor::factory()->create();

    expect(Gate::forUser($supervisor)->allows('viewAny', Asesor::class))->toBeTrue()
        ->and(Gate::forUser($supervisor)->allows('view', $asesor))->toBeTrue();
})->with(['super_admin', 'Jefe de operaciones', 'Jefe de creditos']);

it('fails closed for unknown roles and inactive accounts', function (): void {
    $roleless = User::factory()->create();
    $inactive = User::factory()->create(['active' => false]);
    $inactive->assignRole('Jefe de creditos');
    $asesor = Asesor::factory()->create();

    foreach ([$roleless, $inactive] as $reader) {
        expect(Gate::forUser($reader)->allows('viewAny', Asesor::class))->toBeFalse()
            ->and(Gate::forUser($reader)->allows('view', $asesor))->toBeFalse();
    }
});

it('never allows physical deletion of an advisor', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $asesor = Asesor::factory()->create();

    foreach (['delete', 'deleteAny', 'forceDelete', 'restore'] as $ability) {
        expect(Gate::forUser($admin)->allows($ability, $asesor))->toBeFalse();
    }
});
