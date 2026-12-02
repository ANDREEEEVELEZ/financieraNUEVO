<?php

use App\Models\TramoCredito;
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

it('allows only super_admin to manage tramos', function (string $role, bool $allowed): void {
    $user = User::factory()->create();
    if ($role !== 'sin rol') {
        $user->assignRole($role);
    }
    $tramo = TramoCredito::factory()->create();

    expect(Gate::forUser($user)->allows('viewAny', TramoCredito::class))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('create', TramoCredito::class))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('update', $tramo))->toBe($allowed);
})->with([
    ['super_admin', true],
    ['Jefe de creditos', false],
    ['Jefe de operaciones', false],
    ['Asesor', false],
    ['sin rol', false],
]);

it('never allows physical deletion of a tramo', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $tramo = TramoCredito::factory()->create();

    foreach (['delete', 'deleteAny', 'forceDelete', 'restore'] as $ability) {
        expect(Gate::forUser($admin)->allows($ability, $tramo))->toBeFalse();
    }
});

it('rejects management by an inactive super_admin', function (): void {
    $admin = User::factory()->create(['active' => false]);
    $admin->assignRole('super_admin');
    $tramo = TramoCredito::factory()->create();

    expect(Gate::forUser($admin)->allows('create', TramoCredito::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $tramo))->toBeFalse();
});
