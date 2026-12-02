<?php

use App\Models\Categoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('keeps categories and subcategories in the same persisted hierarchy', function () {
    $parent = Categoria::create(['nombre' => 'Operación', 'tipo' => 'egreso', 'estado' => 'activa']);
    $child = Categoria::create(['nombre' => 'Transporte', 'tipo' => 'egreso', 'parent_id' => $parent->id, 'estado' => 'activa']);

    expect($parent->hijas->first()->is($child))->toBeTrue()
        ->and($child->padre->is($parent))->toBeTrue();
    $child->delete();
    expect($child->fresh()->estado->value)->toBe('inactiva');
    $this->assertDatabaseCount('categorias', 2);
});

it('does not expose legacy repair commands that overwrite group installment balances', function () {
    $commands = Artisan::all();

    expect(array_key_exists('prestamos:sincronizar-montos', $commands))->toBeFalse()
        ->and(array_key_exists('cuotas:verificar', $commands))->toBeFalse();
});
