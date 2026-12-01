<?php

use App\Models\Persona;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('keeps persona identifiers unique across separate factory calls with repeated random input', function () {
    $faker = fake('es_PE');
    $faker->unique(true);

    try {
        $faker->seed(12345);
        $first = Persona::factory()->create();
        $faker->seed(12345);
        $second = Persona::factory()->create();

        expect($second->dni)->not->toBe($first->dni);
        expect($second->correo)->not->toBe($first->correo);
        expect(Persona::query()->count())->toBe(2);
        expect($second->dni)->toMatch('/^\d{8}$/');
        expect($second->correo)->toEndWith('@example.com');
    } finally {
        $faker->seed();
        $faker->unique(true);
    }
});
