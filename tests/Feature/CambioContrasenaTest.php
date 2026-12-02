<?php

use App\Filament\Dashboard\Pages\CambiarContrasena;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('redirects every panel route until the first-login password is changed', function (): void {
    $admin = User::factory()->create(['must_change_password' => true]);
    $admin->assignRole('super_admin');

    $this->actingAs($admin);

    $this->get('/dashboard')
        ->assertRedirect('/dashboard/cambiar-contrasena');

    $this->get('/dashboard/cambiar-contrasena')->assertOk();
});

it('clears the flag and stores the new password after the change', function (): void {
    $admin = User::factory()->create(['must_change_password' => true]);

    Livewire::actingAs($admin)
        ->test(CambiarContrasena::class)
        ->fillForm([
            'password' => 'nueva-clave-123',
            'password_confirmation' => 'nueva-clave-123',
        ])
        ->call('cambiar')
        ->assertHasNoFormErrors();

    expect($admin->fresh()->must_change_password)->toBeFalse()
        ->and(Hash::check('nueva-clave-123', $admin->fresh()->password))->toBeTrue();
});

it('rejects the change when the confirmation does not match', function (): void {
    $admin = User::factory()->create(['must_change_password' => true]);

    Livewire::actingAs($admin)
        ->test(CambiarContrasena::class)
        ->fillForm([
            'password' => 'nueva-clave-123',
            'password_confirmation' => 'otra-clave-999',
        ])
        ->call('cambiar')
        ->assertHasFormErrors(['password_confirmation']);

    expect($admin->fresh()->must_change_password)->toBeTrue();
});
