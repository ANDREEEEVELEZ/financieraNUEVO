<?php

use App\Enums\EstadoPrestamo;
use App\Models\CuotaGrupal;
use App\Models\Grupo;
use App\Models\Participacion;
use App\Models\Prestamo;
use App\Models\ProductoFinanciero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

describe('Prestamo', function () {
    it('asocia el préstamo grupal con su grupo y producto financiero', function () {
        $prestamo = Prestamo::factory()->create();

        expect($prestamo->tipo)->toBe('grupal')
            ->and($prestamo->grupo)->toBeInstanceOf(Grupo::class)
            ->and($prestamo->cliente)->toBeNull()
            ->and($prestamo->productoFinanciero)->toBeInstanceOf(ProductoFinanciero::class)
            ->and($prestamo->productoFinanciero->tipo)->toBe('grupal');
    });

    it('expone cuotas atómicas a través de las participaciones', function () {
        $prestamo = Prestamo::factory()->create();

        $participacionA = Participacion::factory()->create([
            'prestamo_id' => $prestamo->id,
            'monto_participacion' => '100.00',
        ]);
        $participacionB = Participacion::factory()->create([
            'prestamo_id' => $prestamo->id,
            'monto_participacion' => '200.00',
        ]);

        $participacionA->cuotas()->create([
            'numero_cuota' => 1,
            'fecha_vencimiento' => '2026-12-01',
            'monto_capital' => '100.00',
            'monto_interes' => '10.00',
            'estado' => 'pendiente',
        ]);
        $participacionB->cuotas()->create([
            'numero_cuota' => 1,
            'fecha_vencimiento' => '2026-12-01',
            'monto_capital' => '200.00',
            'monto_interes' => '20.00',
            'estado' => 'pendiente',
        ]);

        expect($prestamo->participaciones()->count())->toBe(2)
            ->and($prestamo->cuotas()->count())->toBe(2)
            ->and($prestamo->cuotas->first())->toBeInstanceOf(\App\Models\CuotaIndividual::class);

        $cuotaGrupal = CuotaGrupal::query()
            ->where('prestamo_id', $prestamo->id)
            ->where('numero_cuota', 1)
            ->first();

        expect($cuotaGrupal)->not->toBeNull()
            ->and((string) $cuotaGrupal->monto_capital)->toBe('300.00')
            ->and((string) $cuotaGrupal->monto_interes)->toBe('30.00')
            ->and((string) $cuotaGrupal->monto_total)->toBe('330.00')
            ->and($cuotaGrupal->integrantes)->toBe(2);
    });

    it('no genera cuotas ni movimientos de caja al crear o aprobar un préstamo', function () {
        $prestamo = Prestamo::factory()->create();

        expect($prestamo->estado)->toBe(EstadoPrestamo::Pendiente)
            ->and(DB::table('cuota_individual')->count())->toBe(0)
            ->and(DB::table('pagos')->count())->toBe(0)
            ->and(DB::table('detalles_pago')->count())->toBe(0)
            ->and(DB::table('movimiento_financiero')->count())->toBe(0);

        $prestamo->update([
            'estado' => EstadoPrestamo::Aprobado,
            'monto_aprobado' => '1000.00',
            'fecha_aprobacion' => now()->toDateString(),
        ]);

        $prestamo->refresh();

        expect($prestamo->estado)->toBe(EstadoPrestamo::Aprobado)
            ->and(DB::table('cuota_individual')->count())->toBe(0)
            ->and(DB::table('pagos')->count())->toBe(0)
            ->and(DB::table('detalles_pago')->count())->toBe(0)
            ->and(DB::table('movimiento_financiero')->count())->toBe(0);
    });

    it('modela los ocho estados del préstamo en minúsculas', function () {
        expect(EstadoPrestamo::cases())->toHaveCount(8);

        foreach (EstadoPrestamo::cases() as $estado) {
            expect($estado->value)->toBe(mb_strtolower($estado->value));
        }

        expect(EstadoPrestamo::Pendiente->value)->toBe('pendiente')
            ->and(EstadoPrestamo::Observado->value)->toBe('observado')
            ->and(EstadoPrestamo::Aprobado->value)->toBe('aprobado')
            ->and(EstadoPrestamo::Firmado->value)->toBe('firmado')
            ->and(EstadoPrestamo::Activo->value)->toBe('activo')
            ->and(EstadoPrestamo::Finalizado->value)->toBe('finalizado')
            ->and(EstadoPrestamo::Rechazado->value)->toBe('rechazado')
            ->and(EstadoPrestamo::Cancelado->value)->toBe('cancelado');

        $prestamo = Prestamo::factory()->activo()->create();

        expect($prestamo->estado)->toBe(EstadoPrestamo::Activo)
            ->and((string) $prestamo->monto_final)->toBe('1000.00')
            ->and($prestamo->fecha_desembolso)->not->toBeNull();
    });
});
