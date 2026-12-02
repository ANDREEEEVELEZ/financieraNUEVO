<?php

use App\Models\Asesor;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('denies the panel to a retired advisor even while the user account is active', function () {
    $advisor = Asesor::factory()->create(['estado' => 'inactivo']);
    $advisor->user->assignRole(Role::findOrCreate('Asesor', 'web'));

    expect($advisor->user->canAccessPanel(Filament::getPanel('dashboard')))->toBeFalse();
});

it('denies protected reports to a retired advisor using the canonical estado column', function () {
    $advisor = Asesor::factory()->create(['estado' => 'inactivo']);
    $advisor->user->assignRole(Role::findOrCreate('Asesor', 'web'));

    $this->actingAs($advisor->user)->get(route('pagos.exportar.pdf'))->assertForbidden();
});

it('denies an inactive account the panel and protected export even with an active advisor profile', function () {
    $advisor = Asesor::factory()->create(['estado' => 'activo']);
    $user = $advisor->user;
    $user->assignRole(Role::findOrCreate('Asesor', 'web'));
    $user->update(['active' => false]);

    expect($user->canAccessPanel(Filament::getPanel('dashboard')))->toBeFalse();
    $this->actingAs($user)->get(route('pagos.exportar.pdf'))->assertForbidden();
});
