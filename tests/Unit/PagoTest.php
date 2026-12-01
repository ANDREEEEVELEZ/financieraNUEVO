<?php

use App\Models\CuotaIndividual;
use App\Models\Mora;
use App\Models\Participacion;
use App\Models\Prestamo;
use App\Models\User;
use App\Services\PagoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

function paymentOperator(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('Jefe de operaciones', 'web'));

    return $user;
}

function paymentQuota(Prestamo $loan, string $capital = '100.00', string $interest = '10.00'): CuotaIndividual
{
    $participation = Participacion::factory()->create(['prestamo_id' => $loan->id]);

    return CuotaIndividual::factory()->create([
        'participacion_id' => $participation->id,
        'monto_capital' => $capital,
        'monto_interes' => $interest,
    ]);
}

function paymentLine(CuotaIndividual $quota, string $capital, string $interest = '0.00', string $lateFee = '0.00'): array
{
    return [
        'cuota_individual_id' => $quota->id,
        'monto_capital' => $capital,
        'monto_interes' => $interest,
        'monto_mora' => $lateFee,
    ];
}

it('records one operation across two clients through atomic installment details', function () {
    $loan = Prestamo::factory()->activo()->create();
    $first = paymentQuota($loan);
    $second = paymentQuota($loan);
    $actor = paymentOperator();
    $payment = app(PagoService::class)->registrar($loan, $actor, '120.00', [
        paymentLine($first, '100.00', '10.00'),
        paymentLine($second, '10.00'),
    ], 'transferencia', 'OP-001');

    expect($payment->prestamo->is($loan))->toBeTrue()
        ->and($payment->detalles)->toHaveCount(2)
        ->and($payment->detalles->first()->cuotaIndividual->participacion->cliente)->not->toBeNull()
        ->and($payment->monto)->toBe('120.00')
        ->and($payment->estado->value)->toBe('registrado')
        ->and($payment->registrado_por_id)->toBe($actor->id)
        ->and($payment->registradoPor->is($actor))->toBeTrue();
    $this->assertDatabaseCount('movimiento_financiero', 1);
    $this->assertDatabaseHas('movimiento_financiero', ['referencia_tipo' => 'pago', 'referencia_id' => $payment->id, 'creado_por_id' => $actor->id]);
});

it('settles a full installment and finalizes the loan with an audit entry', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    app(PagoService::class)->registrar($loan, paymentOperator(), '110.00', [paymentLine($quota, '100.00', '10.00')]);

    expect($quota->fresh()->estado->value)->toBe('pagada')
        ->and($loan->fresh()->estado->value)->toBe('finalizado');
    $this->assertDatabaseHas('prestamo_historial', ['prestamo_id' => $loan->id, 'desde' => 'activo', 'hacia' => 'finalizado']);
});

it('keeps a partially paid loan active and derives the exact remaining principal', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan, '200.00', '0.00');
    app(PagoService::class)->registrar($loan, paymentOperator(), '100.00', [paymentLine($quota, '100.00')]);

    expect($loan->fresh()->estado->value)->toBe('activo');
    $this->assertDatabaseHas('v_cuotas_grupales', ['prestamo_id' => $loan->id, 'saldo_capital' => '100.00']);
});

it('rejects collection before disbursement without writing partial financial records', function () {
    $loan = Prestamo::factory()->aprobado()->create();
    $quota = paymentQuota($loan);
    expect(fn () => app(PagoService::class)->registrar($loan, paymentOperator(), '10.00', [paymentLine($quota, '10.00')]))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('pagos', 0);
    $this->assertDatabaseCount('detalles_pago', 0);
    $this->assertDatabaseCount('movimiento_financiero', 0);
});

it('uses registered payment state instead of the retired payment approval workflow', function () {
    $loan = Prestamo::factory()->activo()->create();
    $payment = app(PagoService::class)->registrar($loan, paymentOperator(), '10.00', [paymentLine(paymentQuota($loan), '10.00')]);

    expect($payment->estado->value)->toBe('registrado');
    $this->assertDatabaseHas('movimiento_financiero', ['referencia_tipo' => 'pago', 'referencia_id' => $payment->id, 'tipo' => 'ingreso', 'monto' => '10.00']);
});

it('allocates late fees separately and does not finalize while a fee remains unpaid', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $mora = Mora::factory()->create(['cuota_individual_id' => $quota->id, 'monto_mora' => '5.00']);
    $actor = paymentOperator();
    app(PagoService::class)->registrar($loan, $actor, '110.00', [paymentLine($quota, '100.00', '10.00')]);
    expect($loan->fresh()->estado->value)->toBe('activo');
    app(PagoService::class)->registrar($loan->fresh(), $actor, '5.00', [paymentLine($quota, '0.00', '0.00', '5.00')]);

    expect($mora->fresh()->estado->value)->toBe('pagada')
        ->and($loan->fresh()->estado->value)->toBe('finalizado');
});

it('reverses only the selected payment and keeps other valid allocations', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan, '200.00', '0.00');
    $actor = paymentOperator();
    $service = app(PagoService::class);
    $service->registrar($loan, $actor, '100.00', [paymentLine($quota, '100.00')]);
    $second = $service->registrar($loan, $actor, '50.00', [paymentLine($quota, '50.00')]);
    $service->anular($second, $actor, 'Comprobante duplicado');

    expect($second->fresh()->estado->value)->toBe('anulado');
    $this->assertDatabaseHas('v_cuotas_grupales', ['prestamo_id' => $loan->id, 'saldo_total' => '100.00']);
    $this->assertDatabaseHas('movimiento_financiero', ['referencia_tipo' => 'reversion_pago', 'referencia_id' => $second->id, 'tipo' => 'egreso', 'monto' => '50.00']);
});

it('reopens financially settled debt on reversal without deleting history or duplicating the counterentry', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $actor = paymentOperator();
    $service = app(PagoService::class);
    $payment = $service->registrar($loan, $actor, '110.00', [paymentLine($quota, '100.00', '10.00')]);
    $reverser = paymentOperator();
    $service->anular($payment, $reverser, 'Operación revertida');
    $service->anular($payment, $reverser, 'Reintento');

    expect($loan->fresh()->estado->value)->toBe('activo');
    $this->assertDatabaseCount('pagos', 1);
    $this->assertDatabaseCount('detalles_pago', 1);
    $this->assertDatabaseCount('movimiento_financiero', 2);
    $this->assertDatabaseHas('prestamo_historial', ['desde' => 'finalizado', 'hacia' => 'activo']);
    expect($payment->fresh()->registrado_por_id)->toBe($actor->id);
    $this->assertDatabaseHas('movimiento_financiero', ['referencia_tipo' => 'reversion_pago', 'referencia_id' => $payment->id, 'creado_por_id' => $reverser->id]);
});

it('rejects distributions whose total differs from the receipt amount', function () {
    $loan = Prestamo::factory()->activo()->create();
    expect(fn () => app(PagoService::class)->registrar($loan, paymentOperator(), '11.00', [paymentLine(paymentQuota($loan), '10.00')]))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('pagos', 0);
});

it('rejects installments belonging to another loan', function () {
    $loan = Prestamo::factory()->activo()->create();
    $foreign = paymentQuota(Prestamo::factory()->activo()->create());
    expect(fn () => app(PagoService::class)->registrar($loan, paymentOperator(), '10.00', [paymentLine($foreign, '10.00')]))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('pagos', 0);
});

it('rejects component overpayments and duplicate installment lines', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $service = app(PagoService::class);
    $actor = paymentOperator();
    expect(fn () => $service->registrar($loan, $actor, '101.00', [paymentLine($quota, '101.00')]))->toThrow(ValidationException::class);
    expect(fn () => $service->registrar($loan, $actor, '20.00', [paymentLine($quota, '10.00'), paymentLine($quota, '10.00')]))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('pagos', 0);
});

it('rejects duplicate operation codes within a loan without double posting', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $actor = paymentOperator();
    $service = app(PagoService::class);
    $service->registrar($loan, $actor, '10.00', [paymentLine($quota, '10.00')], 'transferencia', 'DUP-1');
    expect(fn () => $service->registrar($loan, $actor, '10.00', [paymentLine($quota, '10.00')], 'transferencia', 'DUP-1'))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('pagos', 1);
    $this->assertDatabaseCount('movimiento_financiero', 1);
});

it('denies an actor without collection access', function () {
    $loan = Prestamo::factory()->activo()->create();
    expect(fn () => app(PagoService::class)->registrar($loan, User::factory()->create(), '10.00', [paymentLine(paymentQuota($loan), '10.00')]))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('pagos', 0);
});

it('preserves cents exactly and rejects rounding or negative input', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan, '0.30', '0.00');
    $actor = paymentOperator();
    $service = app(PagoService::class);
    $service->registrar($loan, $actor, '0.10', [paymentLine($quota, '0.10')]);
    $service->registrar($loan, $actor, '0.20', [paymentLine($quota, '0.20')]);
    expect(DB::table('detalles_pago')->sum('monto_capital'))->toBe('0.30');
    expect(fn () => $service->registrar($loan, $actor, '0.001', [paymentLine($quota, '0.001')]))->toThrow(ValidationException::class);
    expect(fn () => $service->registrar($loan, $actor, '-1.00', [paymentLine($quota, '-1.00')]))->toThrow(ValidationException::class);
});

it('rolls back the receipt and all distributions when the ledger insert fails', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    \App\Models\MovimientoFinanciero::creating(function (): never {
        throw new RuntimeException('Injected ledger failure');
    });

    try {
        expect(fn () => app(PagoService::class)->registrar($loan, paymentOperator(), '110.00', [paymentLine($quota, '100.00', '10.00')]))
            ->toThrow(RuntimeException::class, 'Injected ledger failure');
    } finally {
        \App\Models\MovimientoFinanciero::flushEventListeners();
    }

    $this->assertDatabaseCount('pagos', 0);
    $this->assertDatabaseCount('detalles_pago', 0);
    $this->assertDatabaseCount('movimiento_financiero', 0);
    expect($loan->fresh()->estado->value)->toBe('activo');
});

it('denies collection from another advisor portfolio even for an active advisor', function () {
    $advisor = \App\Models\Asesor::factory()->create();
    $advisor->user->assignRole(Role::findOrCreate('Asesor', 'web'));
    $loan = Prestamo::factory()->activo()->create(['asesor_id' => \App\Models\Asesor::factory()->create()->id]);

    expect(fn () => app(PagoService::class)->registrar($loan, $advisor->user, '10.00', [paymentLine(paymentQuota($loan), '10.00')]))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('pagos', 0);
});

it('rejects malformed quota identifiers instead of relying on SQL numeric coercion', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $line = paymentLine($quota, '10.00');
    $line['cuota_individual_id'] = $quota->id.'invalid';

    expect(fn () => app(PagoService::class)->registrar($loan, paymentOperator(), '10.00', [$line]))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('pagos', 0);
});

it('does not reverse a payment using a caller-rebound loan identifier', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $actor = paymentOperator();
    $payment = app(PagoService::class)->registrar($loan, $actor, '110.00', [paymentLine($quota, '100.00', '10.00')]);
    $other = Prestamo::factory()->create(['estado' => 'finalizado']);
    $payment->prestamo_id = $other->id;

    expect(fn () => app(PagoService::class)->anular($payment, $actor, 'Identificador manipulado'))
        ->toThrow(ValidationException::class);
    expect($payment->fresh()->estado->value)->toBe('registrado')
        ->and($other->fresh()->estado->value)->toBe('finalizado');
    $this->assertDatabaseCount('movimiento_financiero', 1);
});

it('rejects reversal of a header without its distribution and original cash entry', function () {
    $payment = \App\Models\Pago::factory()->create();

    expect(fn () => app(PagoService::class)->anular($payment, paymentOperator(), 'Registro incompleto'))
        ->toThrow(ValidationException::class);
    expect($payment->fresh()->estado->value)->toBe('registrado');
    $this->assertDatabaseCount('movimiento_financiero', 0);
});

it('rejects reversal when an imported or externally tampered distribution does not reconcile', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $actor = paymentOperator();
    $payment = app(PagoService::class)->registrar($loan, $actor, '10.00', [paymentLine($quota, '10.00')]);
    DB::table('detalles_pago')->where('pago_id', $payment->id)->update(['monto_capital' => '9.00']);

    expect(fn () => app(PagoService::class)->anular($payment, $actor, 'Datos inconsistentes'))
        ->toThrow(ValidationException::class);
    expect($payment->fresh()->estado->value)->toBe('registrado');
    $this->assertDatabaseCount('movimiento_financiero', 1);
});

it('prevents rewriting posted receipt and distribution amounts through Eloquent', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $payment = app(PagoService::class)->registrar($loan, paymentOperator(), '10.00', [paymentLine($quota, '10.00')]);
    $detail = $payment->detalles->first();
    $otherActor = paymentOperator();
    $snapshot = fn (): array => [
        DB::table('pagos')->orderBy('id')->get()->toJson(),
        DB::table('detalles_pago')->orderBy('id')->get()->toJson(),
        DB::table('movimiento_financiero')->orderBy('id')->get()->toJson(),
    ];
    $before = $snapshot();

    expect(fn () => $payment->update(['monto' => '1.00']))->toThrow(LogicException::class);
    expect(fn () => \App\Models\Pago::whereKey($payment->id)->update(['prestamo_id' => Prestamo::factory()->create()->id]))->toThrow(LogicException::class);
    expect(fn () => $detail->update(['monto_capital' => '1.00']))->toThrow(LogicException::class);
    expect(fn () => \App\Models\DetallePago::whereKey($detail->id)->update(['monto_capital' => '1.00']))->toThrow(LogicException::class);
    expect(fn () => $payment->fresh()->update(['registrado_por_id' => $otherActor->id]))->toThrow(LogicException::class);
    expect(fn () => \App\Models\Pago::whereKey($payment->id)->update(['registrado_por_id' => $otherActor->id]))->toThrow(LogicException::class);
    expect($snapshot())->toBe($before);
});

it('allows an active advisor to collect both direct and group-fallback portfolio loans', function (string $ownership) {
    $advisor = \App\Models\Asesor::factory()->create();
    $advisor->user->assignRole(Role::findOrCreate('Asesor', 'web'));
    $group = \App\Models\Grupo::factory()->create(['asesor_id' => $advisor->id]);
    $loan = Prestamo::factory()->activo()->create([
        'grupo_id' => $group->id,
        'asesor_id' => $ownership === 'direct' ? $advisor->id : null,
    ]);

    $payment = app(PagoService::class)->registrar($loan, $advisor->user, '10.00', [paymentLine(paymentQuota($loan), '10.00')]);

    expect($payment->estado->value)->toBe('registrado');
})->with(['direct', 'group']);

it('keeps partial late fees outstanding without altering the original fee snapshot', function () {
    $loan = Prestamo::factory()->activo()->create();
    $quota = paymentQuota($loan);
    $quota->update(['fecha_vencimiento' => today()->subDay()]);
    $fee = Mora::factory()->create(['cuota_individual_id' => $quota->id, 'monto_mora' => '5.00']);
    app(PagoService::class)->registrar($loan, paymentOperator(), '112.50', [paymentLine($quota, '100.00', '10.00', '2.50')]);

    expect($fee->fresh()->estado->value)->toBe('parcialmente_pagada')
        ->and($fee->fresh()->monto_mora)->toBe('5.00')
        ->and($quota->fresh()->estado->value)->toBe('vencida')
        ->and($loan->fresh()->estado->value)->toBe('activo');
});

it('aggregates all payment components together instead of issuing a query per component', function () {
    $loan = Prestamo::factory()->activo()->create();
    $first = paymentQuota($loan);
    $second = paymentQuota($loan);
    $actor = paymentOperator();
    $aggregations = 0;
    DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (&$aggregations): void {
        if (str_contains(strtolower($query->sql), 'sum(') && str_contains($query->sql, '`detalles_pago`')) {
            $aggregations++;
        }
    });

    app(PagoService::class)->registrar($loan, $actor, '20.00', [paymentLine($first, '10.00'), paymentLine($second, '10.00')]);

    expect($aggregations)->toBeLessThanOrEqual(4);
});
