<?php

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

describe('Modelo Asesor', function () {
    it('crea un asesor con persona y usuario', function () {
        $asesor = Asesor::factory()->create();

        expect($asesor)->toBeInstanceOf(Asesor::class)
            ->and($asesor->persona)->toBeInstanceOf(Persona::class)
            ->and($asesor->user)->toBeInstanceOf(User::class)
            ->and($asesor->codigo_asesor)->toStartWith('ASR-');
    });

    it('castea estado como el enum de registro', function () {
        $asesor = Asesor::factory()->create(['estado' => 'inactivo']);

        expect($asesor->estado)->toBe(EstadoRegistro::Inactivo);

        $asesor->estado = EstadoRegistro::Activo;
        $asesor->save();

        expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Activo);
    });

    it('retira logicamente al eliminar', function () {
        $asesor = Asesor::factory()->create();
        $id = $asesor->id;
        $observedState = null;
        Asesor::deleted(function (Asesor $retired) use (&$observedState): void {
            $observedState = $retired->fresh()->estado;
        });

        try {
            expect($asesor->delete())->toBeTrue();

            $retirado = Asesor::find($id);
            expect($retirado)->not->toBeNull()
                ->and($retirado->estado)->toBe(EstadoRegistro::Inactivo)
                ->and($observedState)->toBe(EstadoRegistro::Inactivo);
        } finally {
            Asesor::flushEventListeners();
        }
    });

    it('does not announce retirement when persistence is vetoed', function () {
        $asesor = Asesor::factory()->create();
        $before = $asesor->fresh()->getRawOriginal();
        $deleted = false;
        Asesor::saving(fn (): bool => false);
        Asesor::deleted(function () use (&$deleted): void {
            $deleted = true;
        });

        try {
            expect($asesor->delete())->toBeFalse();
            expect($deleted)->toBeFalse();
            expect($asesor->fresh()->getRawOriginal())->toBe($before);
        } finally {
            Asesor::flushEventListeners();
        }
    });

    it('rechaza el borrado fisico', function () {
        $asesor = Asesor::factory()->create();
        $before = $asesor->fresh()->getRawOriginal();

        expect(fn () => $asesor->forceDelete())->toThrow(LogicException::class);
        expect(fn () => Asesor::whereKey($asesor->id)->delete())->toThrow(LogicException::class);
        expect(fn () => Asesor::whereKey($asesor->id)->forceDelete())->toThrow(LogicException::class);
        expect($asesor->fresh()->getRawOriginal())->toBe($before);
    });

    it('rejects truncation before issuing SQL and preserves advisor records', function () {
        Asesor::factory()->count(2)->create();
        $before = DB::table('asesores')->orderBy('id')->get()->toJson();

        foreach ([fn () => Asesor::query()->truncate(), fn () => Asesor::truncate()] as $truncate) {
            $rejected = false;
            $queries = DB::connection()->pretend(function () use ($truncate, &$rejected): void {
                try {
                    $truncate();
                } catch (LogicException) {
                    $rejected = true;
                }
            });

            expect($queries)->toBe([]);
            expect($rejected)->toBeTrue();
            expect(DB::table('asesores')->orderBy('id')->get()->toJson())->toBe($before);
        }
    });

    it('mantiene las relaciones persona y user', function () {
        $asesor = Asesor::factory()->create();

        expect($asesor->persona)->toBeInstanceOf(Persona::class)
            ->and($asesor->user)->toBeInstanceOf(User::class);
    });
});
