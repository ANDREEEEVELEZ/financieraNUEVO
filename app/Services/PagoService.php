<?php

namespace App\Services;

use App\Enums\EstadoCuota;
use App\Enums\EstadoDetallePago;
use App\Enums\EstadoMora;
use App\Enums\EstadoPago;
use App\Enums\EstadoPrestamo;
use App\Models\CuotaIndividual;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\Prestamo;
use App\Models\PrestamoHistorial;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PagoService
{
    private const COMPONENTS = ['monto_capital', 'monto_interes', 'monto_mora'];

    public function registrar(Prestamo $prestamo, User $actor, string $monto, array $detalles, string $metodo = 'efectivo', ?string $codigoOperacion = null): Pago
    {
        Gate::forUser($actor)->authorize('create', Pago::class);
        $total = Money::cents($monto);
        if ($total === 0 || $detalles === [] || trim($metodo) === '' || strlen($metodo) > 30 || strlen($codigoOperacion ?? '') > 50) {
            $this->invalid('El pago necesita un monto positivo, método y distribución.');
        }

        return DB::transaction(function () use ($prestamo, $actor, $monto, $total, $detalles, $metodo, $codigoOperacion): Pago {
            $loan = Prestamo::query()->lockForUpdate()->findOrFail($prestamo->id);
            if (! Prestamo::query()->visiblePorUsuario($actor)->whereKey($loan->id)->exists()) {
                throw new AuthorizationException('El préstamo no pertenece a tu cartera.');
            }
            if ($loan->estado !== EstadoPrestamo::Activo) {
                $this->invalid('Solo se pueden registrar pagos de préstamos desembolsados y activos.');
            }
            $codigoOperacion = $codigoOperacion !== null && trim($codigoOperacion) !== '' ? trim($codigoOperacion) : null;
            if ($codigoOperacion !== null && $loan->pagos()->where('codigo_operacion', $codigoOperacion)->exists()) {
                $this->invalid('El código de operación ya fue registrado para este préstamo.');
            }

            foreach ($detalles as &$detail) {
                if (! is_array($detail) || filter_var($detail['cuota_individual_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                    $this->invalid('Cada detalle debe identificar una cuota válida.');
                }
                $detail['cuota_individual_id'] = (int) $detail['cuota_individual_id'];
            }
            unset($detail);
            $ids = array_column($detalles, 'cuota_individual_id');
            if (count($ids) !== count($detalles) || count(array_unique($ids)) !== count($ids)) {
                $this->invalid('Cada cuota debe aparecer una sola vez.');
            }
            $quotas = CuotaIndividual::query()->with(['participacion', 'mora'])
                ->whereHas('participacion', fn ($query) => $query->where('prestamo_id', $loan->id))
                ->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($quotas->count() !== count($ids)) {
                $this->invalid('Las cuotas deben pertenecer al préstamo del pago.');
            }

            $allocated = 0;
            $lines = [];
            foreach ($detalles as $detail) {
                $quota = $quotas->get($detail['cuota_individual_id']);
                if ($quota->estado === EstadoCuota::Cancelada) {
                    $this->invalid('No se puede cobrar una cuota condonada.');
                }
                $line = ['cuota_individual_id' => $quota->id, 'estado' => EstadoDetallePago::Activo];
                $lineTotal = 0;
                $paid = $this->aplicado($quota->id);
                foreach (self::COMPONENTS as $component) {
                    $value = Money::cents($detail[$component] ?? '0.00');
                    $original = $component === 'monto_mora' ? ($quota->mora?->monto_mora ?? '0.00') : $quota->{$component};
                    if ($value > Money::cents($original) - $paid[$component]) {
                        $this->invalid('La distribución supera el saldo del componente de la cuota.');
                    }
                    $line[$component] = Money::decimal($value);
                    $lineTotal += $value;
                }
                if ($lineTotal === 0) {
                    $this->invalid('Cada detalle debe aplicar un monto positivo.');
                }
                $allocated += $lineTotal;
                if ($allocated > $total) {
                    $this->invalid('La distribución supera el monto del pago.');
                }
                $lines[] = $line;
            }
            if ($allocated !== $total) {
                $this->invalid('La suma de los detalles debe ser igual al monto del pago.');
            }

            $payment = $loan->pagos()->create([
                'monto' => $monto, 'metodo' => $metodo, 'codigo_operacion' => $codigoOperacion,
                'fecha_pago' => now(), 'registrado_por_id' => $actor->id, 'estado' => EstadoPago::Registrado,
            ]);
            $payment->detalles()->createMany($lines);
            $this->movimiento($payment, $actor, 'ingreso', 'pago', 'Cobro de préstamo');
            foreach ($quotas as $quota) {
                $this->actualizarCuota($quota);
            }
            $this->actualizarPrestamo($loan, $actor, 'Liquidación por pago');

            return $payment->load('detalles.cuotaIndividual.participacion.cliente');
        });
    }

    public function anular(Pago $pago, User $actor, string $motivo): Pago
    {
        Gate::forUser($actor)->authorize('reverse', $pago);
        if (trim($motivo) === '' || mb_strlen($motivo) > 200) {
            $this->invalid('La reversión necesita un motivo de hasta 200 caracteres.');
        }

        return DB::transaction(function () use ($pago, $actor, $motivo): Pago {
            $persisted = Pago::query()->findOrFail($pago->id);
            if ((int) $pago->prestamo_id !== (int) $persisted->prestamo_id) {
                $this->invalid('El préstamo del pago no coincide con el registro persistido.');
            }
            $loan = Prestamo::query()->lockForUpdate()->findOrFail($persisted->prestamo_id);
            $payment = Pago::query()->lockForUpdate()->findOrFail($pago->id);
            if ((int) $payment->prestamo_id !== (int) $loan->id) {
                $this->invalid('El pago cambió de préstamo durante la reversión.');
            }
            if ($payment->estado === EstadoPago::Anulado) {
                return $payment;
            }
            if (! in_array($loan->estado, [EstadoPrestamo::Activo, EstadoPrestamo::Finalizado], true)) {
                $this->invalid('La reversión requiere un préstamo desembolsado.');
            }

            $details = $payment->detalles()->where('estado', 'activo')->orderBy('id')->lockForUpdate()->get();
            $distributed = 0;
            foreach ($details as $detail) {
                foreach (self::COMPONENTS as $component) {
                    $distributed += Money::cents($detail->{$component});
                }
            }
            $incoming = MovimientoFinanciero::query()->where('referencia_tipo', 'pago')
                ->where('referencia_id', $payment->id)->where('tipo', 'ingreso')->where('estado', 'registrado')->get();
            if ($details->isEmpty() || $distributed !== Money::cents($payment->monto)
                || $incoming->count() !== 1 || $incoming->first()->monto !== $payment->monto) {
                $this->invalid('El pago no tiene una distribución y un ingreso de caja consistentes.');
            }
            $quotas = CuotaIndividual::query()->with('mora')
                ->whereHas('participacion', fn ($query) => $query->where('prestamo_id', $loan->id))
                ->whereIn('id', $details->pluck('cuota_individual_id'))
                ->orderBy('id')->lockForUpdate()->get();
            if ($quotas->count() !== $details->count()) {
                $this->invalid('Las cuotas del pago no coinciden con el préstamo persistido.');
            }
            $payment->update(['estado' => EstadoPago::Anulado]);
            $payment->detalles()->update(['estado' => EstadoDetallePago::Anulado->value]);
            $this->movimiento($payment, $actor, 'egreso', 'reversion_pago', 'Reversión: '.$motivo);
            foreach ($quotas as $quota) {
                $this->actualizarCuota($quota);
            }
            $this->actualizarPrestamo($loan, $actor, $motivo);

            return $payment;
        });
    }

    private function aplicado(int $cuotaId): array
    {
        $totals = DB::table('detalles_pago as d')->join('pagos as p', 'p.id', '=', 'd.pago_id')
            ->where('d.cuota_individual_id', $cuotaId)->where('d.estado', 'activo')
            ->where('p.estado', 'registrado')
            ->selectRaw('coalesce(sum(d.monto_capital), 0) as monto_capital,
                coalesce(sum(d.monto_interes), 0) as monto_interes,
                coalesce(sum(d.monto_mora), 0) as monto_mora')->first();

        return array_map(fn ($amount): int => Money::cents((string) $amount), (array) $totals);
    }

    private function actualizarCuota(CuotaIndividual $quota): void
    {
        if ($quota->estado === EstadoCuota::Cancelada) {
            return;
        }
        $applied = $this->aplicado($quota->id);
        $principalPaid = $applied['monto_capital'] === Money::cents($quota->monto_capital)
            && $applied['monto_interes'] === Money::cents($quota->monto_interes);
        $feePaid = $quota->mora === null;
        if ($quota->mora !== null) {
            $paid = $applied['monto_mora'];
            $feePaid = $paid === Money::cents($quota->mora->monto_mora);
            $quota->mora->update(['estado' => $feePaid ? EstadoMora::Pagada : ($paid > 0 ? EstadoMora::ParcialmentePagada : EstadoMora::Pendiente)]);
        }
        $quota->update(['estado' => $principalPaid && $feePaid ? EstadoCuota::Pagada
            : ($quota->fecha_vencimiento->isBefore(today()) ? EstadoCuota::Vencida : EstadoCuota::Pendiente)]);
    }

    private function actualizarPrestamo(Prestamo $loan, User $actor, string $motivo): void
    {
        $settled = $loan->cuotas()->exists() && ! $loan->cuotas()->whereNotIn('cuota_individual.estado', ['pagada', 'cancelada'])->exists();
        $state = $settled ? EstadoPrestamo::Finalizado : EstadoPrestamo::Activo;
        if ($loan->estado !== $state) {
            PrestamoHistorial::create(['prestamo_id' => $loan->id, 'desde' => $loan->estado, 'hacia' => $state, 'actor_id' => $actor->id, 'motivo' => $motivo]);
            $loan->update(['estado' => $state]);
        }
    }

    private function movimiento(Pago $payment, User $actor, string $tipo, string $reference, string $concepto): void
    {
        MovimientoFinanciero::create([
            'tipo' => $tipo, 'monto' => $payment->monto, 'concepto' => $concepto, 'fecha' => now(),
            'referencia_tipo' => $reference, 'referencia_id' => $payment->id, 'creado_por_id' => $actor->id, 'estado' => 'registrado',
        ]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['pago' => $message]);
    }
}
