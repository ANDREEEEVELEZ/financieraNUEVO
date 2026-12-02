<?php

use App\Enums\EstadoCuota;
use App\Enums\EstadoMora;
use App\Enums\EstadoPrestamo;
use App\Models\Asesor;
use App\Models\CuotaGrupal;
use App\Models\CuotaIndividual;
use App\Models\Mora;
use App\Models\Participacion;
use App\Models\Persona;
use App\Models\Prestamo;
use App\Models\PrestamoHistorial;
use App\Models\ProductoFinanciero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

describe('Relaciones financieras', function () {
    it('conecta el préstamo con grupo, asesor, producto, participaciones, cuotas, pagos e historial', function () {
        $asesor = Asesor::query()->create([
            'persona_id' => Persona::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'codigo_asesor' => null,
            'fecha_ingreso' => now()->toDateString(),
            'estado' => 'activo',
        ]);

        $prestamo = Prestamo::factory()->create(['asesor_id' => $asesor->id]);

        expect($prestamo->grupo)->not->toBeNull()
            ->and($prestamo->asesor)->toBeInstanceOf(Asesor::class)
            ->and($prestamo->productoFinanciero)->toBeInstanceOf(ProductoFinanciero::class)
            ->and($prestamo->participaciones)->toHaveCount(0)
            ->and($prestamo->cuotas)->toHaveCount(0)
            ->and($prestamo->pagos()->count())->toBe(0)
            ->and($prestamo->historial)->toHaveCount(0);
    });

    it('conecta la cuota individual con su participación, mora y detalles de pago', function () {
        $cuota = CuotaIndividual::factory()->create();

        expect($cuota->participacion)->toBeInstanceOf(Participacion::class)
            ->and($cuota->mora)->toBeNull()
            ->and($cuota->detallesPago()->count())->toBe(0);

        $mora = Mora::factory()->create(['cuota_individual_id' => $cuota->id]);

        expect($cuota->fresh()->mora)->toBeInstanceOf(Mora::class)
            ->and($mora->cuotaIndividual->is($cuota))->toBeTrue();
    });

    it('modela los estados de cuota y mora en minúsculas', function () {
        expect(array_map(fn (EstadoCuota $estado) => $estado->value, EstadoCuota::cases()))
            ->toBe(['pendiente', 'pagada', 'vencida', 'cancelada']);

        expect(array_map(fn (EstadoMora $estado) => $estado->value, EstadoMora::cases()))
            ->toBe(['pendiente', 'parcialmente_pagada', 'pagada']);

        $cuota = CuotaIndividual::factory()->create(['estado' => 'vencida']);
        $mora = Mora::factory()->create([
            'cuota_individual_id' => $cuota->id,
            'estado' => 'parcialmente_pagada',
        ]);

        expect($cuota->estado)->toBe(EstadoCuota::Vencida)
            ->and($mora->estado)->toBe(EstadoMora::ParcialmentePagada)
            ->and((string) $cuota->fresh()->monto_total)->toBe('110.00');
    });

    it('crea el producto financiero con el tipo que exige el préstamo', function () {
        $grupal = Prestamo::factory()->create();
        $individual = Prestamo::factory()->individual()->create();

        expect($grupal->productoFinanciero->tipo)->toBe('grupal')
            ->and($grupal->grupo)->not->toBeNull()
            ->and($grupal->cliente)->toBeNull()
            ->and($individual->productoFinanciero->tipo)->toBe('individual')
            ->and($individual->cliente)->not->toBeNull()
            ->and($individual->grupo)->toBeNull();
    });

    it('expone la vista de cuotas grupales como solo lectura', function () {
        $prestamo = Prestamo::factory()->create();
        $participacion = Participacion::factory()->create(['prestamo_id' => $prestamo->id]);
        $participacion->cuotas()->create([
            'numero_cuota' => 1,
            'fecha_vencimiento' => '2026-12-01',
            'monto_capital' => '100.00',
            'monto_interes' => '10.00',
            'estado' => 'pendiente',
        ]);

        $cuota = CuotaGrupal::query()->where('prestamo_id', $prestamo->id)->firstOrFail();

        expect($cuota->prestamo)->toBeInstanceOf(Prestamo::class)
            ->and((string) $cuota->saldo_total)->toBe('110.00');

        expect(fn () => $cuota->save())->toThrow(LogicException::class);
        expect(fn () => $cuota->delete())->toThrow(LogicException::class);
        expect(fn () => CuotaGrupal::query()->update(['monto_total' => '0.00']))
            ->toThrow(LogicException::class);
        expect(fn () => CuotaGrupal::query()->delete())->toThrow(LogicException::class);
    });

    it('registra el historial como append-only con actor nulo del sistema', function () {
        $prestamo = Prestamo::factory()->create();

        $historial = PrestamoHistorial::create([
            'prestamo_id' => $prestamo->id,
            'desde' => null,
            'hacia' => EstadoPrestamo::Aprobado,
            'actor_id' => null,
            'motivo' => 'Aprobación automática del sistema',
        ]);

        expect($historial->desde)->toBeNull()
            ->and($historial->hacia)->toBe(EstadoPrestamo::Aprobado)
            ->and($historial->actor_id)->toBeNull()
            ->and($historial->created_at)->not->toBeNull()
            ->and($prestamo->historial()->count())->toBe(1);

        $persistido = DB::table('prestamo_historial')->where('id', $historial->id)->first();

        expect($persistido->actor_id)->toBeNull()
            ->and($persistido->hacia)->toBe('aprobado');

        expect(fn () => $historial->update(['motivo' => 'Cambio no permitido']))
            ->toThrow(LogicException::class);
        expect(fn () => $historial->delete())->toThrow(LogicException::class);
        expect(fn () => PrestamoHistorial::query()->update(['motivo' => 'Cambio masivo']))
            ->toThrow(LogicException::class);
        expect(fn () => PrestamoHistorial::query()->delete())->toThrow(LogicException::class);

        expect(DB::table('prestamo_historial')->where('id', $historial->id)->value('motivo'))
            ->toBe('Aprobación automática del sistema');
    });

    it('no conserva las columnas de los modelos antiguos', function () {
        $prestamo = Prestamo::factory()->create();

        expect($prestamo->getFillable())
            ->not->toContain('monto_prestado_total')
            ->not->toContain('monto_devolver')
            ->not->toContain('cantidad_cuotas')
            ->not->toContain('fecha_prestamo')
            ->not->toContain('frecuencia');

        expect($prestamo->getCasts()['estado'])->toBe(EstadoPrestamo::class)
            ->and($prestamo->getCasts()['monto_solicitado'])->toBe('decimal:2');
    });
});
