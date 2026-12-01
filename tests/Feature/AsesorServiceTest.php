<?php

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Grupo;
use App\Services\AsesorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rejects direct retirement while groups remain assigned', function (EstadoRegistro $groupState) {
    $asesor = Asesor::factory()->create();
    $grupo = Grupo::factory()->create(['asesor_id' => $asesor->id, 'estado' => $groupState]);
    $advisorBefore = $asesor->fresh()->getRawOriginal();
    $accountBefore = $asesor->user->fresh()->getRawOriginal();
    $groupBefore = $grupo->fresh()->getRawOriginal();

    expect(fn () => app(AsesorService::class)->setActive($asesor, false))
        ->toThrow(DomainException::class);

    expect($asesor->fresh()->getRawOriginal())->toBe($advisorBefore);
    expect($asesor->user->fresh()->getRawOriginal())->toBe($accountBefore);
    expect($grupo->fresh()->getRawOriginal())->toBe($groupBefore);
})->with([EstadoRegistro::Activo, EstadoRegistro::Inactivo]);

it('retires an advisor and account through the service when no groups remain assigned', function () {
    $asesor = Asesor::factory()->create();

    app(AsesorService::class)->setActive($asesor, false);

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Inactivo);
    expect($asesor->user->fresh()->active)->toBeFalse();
    $this->assertDatabaseHas('asesores', ['id' => $asesor->id, 'estado' => 'inactivo']);
    $this->assertDatabaseHas('users', ['id' => $asesor->user_id, 'active' => false]);
});

it('allows activation with an assigned group without applying the retirement guard', function () {
    $asesor = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $asesor->user->update(['active' => false]);
    $grupo = Grupo::factory()->create(['asesor_id' => $asesor->id]);
    $groupBefore = $grupo->fresh()->getRawOriginal();

    app(AsesorService::class)->setActive($asesor, true);

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Activo);
    expect($asesor->user->fresh()->active)->toBeTrue();
    expect($grupo->fresh()->getRawOriginal())->toBe($groupBefore);
});
