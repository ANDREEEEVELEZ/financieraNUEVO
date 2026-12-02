<?php

use App\Enums\EstadoMovimiento;
use App\Models\CuotaIndividual;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\Prestamo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('does not turn deletion of an active loan into a cancellation', function () {
    $loan = Prestamo::factory()->activo()->create();

    expect(fn () => $loan->delete())->toThrow(LogicException::class);
    expect($loan->fresh()->estado->value)->toBe('activo');
});

it('does not turn installment deletion into an unauthorized debt condonation', function () {
    $quota = CuotaIndividual::factory()->create();

    expect(fn () => $quota->delete())->toThrow(LogicException::class);
    expect($quota->fresh()->estado->value)->toBe('pendiente');
});

it('requires the reversal service instead of logically deleting a posted payment', function () {
    $payment = Pago::factory()->create();

    expect(fn () => $payment->delete())->toThrow(LogicException::class);
    expect($payment->fresh()->estado->value)->toBe('registrado');
});

it('keeps cash ledger entries immutable through deletion', function () {
    $movement = MovimientoFinanciero::create([
        'tipo' => 'ingreso', 'concepto' => 'Cobro de prueba', 'monto' => '10.00',
        'fecha' => now(), 'creado_por_id' => User::factory()->create()->id, 'estado' => 'registrado',
    ]);

    expect(fn () => $movement->delete())->toThrow(LogicException::class);
    expect($movement->fresh()->estado)->toBe(EstadoMovimiento::Registrado);
});

it('rejects rewriting a posted cash ledger amount through instance and bulk updates', function () {
    $movement = MovimientoFinanciero::create([
        'tipo' => 'ingreso', 'concepto' => 'Cobro de prueba', 'monto' => '10.00',
        'fecha' => now(), 'creado_por_id' => User::factory()->create()->id, 'estado' => 'registrado',
    ]);

    expect(fn () => $movement->update(['monto' => '99.00']))->toThrow(LogicException::class);
    expect(fn () => MovimientoFinanciero::whereKey($movement->id)->update(['monto' => '99.00']))->toThrow(LogicException::class);
    expect(fn () => $movement->increment('monto'))->toThrow(LogicException::class);
    expect(fn () => MovimientoFinanciero::whereKey($movement->id)->decrement('monto'))->toThrow(LogicException::class);
    expect(fn () => MovimientoFinanciero::query()->upsert([
        array_merge($movement->getAttributes(), ['monto' => '99.00']),
    ], ['id'], ['monto']))->toThrow(LogicException::class);
    expect($movement->fresh()->monto)->toBe('10.00');
});
