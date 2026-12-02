<?php

namespace App\Aplicacion\Credito;

use App\Dominio\Credito\MontosTramo;
use App\Enums\Elegibilidad;
use App\Enums\EstadoRegistro;
use App\Models\Cliente;
use App\Models\TramoCredito;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Credit policy for an individual client: tramo, eligibility and cycle.
 * Graduation, punishment and refinancing belong to later slices (ADR 0010,
 * ADR 0011); this service owns the R11.1 rules of ADR 0004.
 */
class CreditoService
{
    private const DECISION_ROLES = ['super_admin', 'Jefe de creditos', 'Jefe de operaciones'];

    public function tramoActivo(int $ciclo): TramoCredito
    {
        $tramo = TramoCredito::query()
            ->where('ciclo', $ciclo)
            ->where('estado', EstadoRegistro::Activo->value)
            ->first();

        if ($tramo === null) {
            throw new DomainException("No hay tramo activo para el ciclo {$ciclo}.");
        }

        return $tramo;
    }

    /**
     * @return list<string> Decimal strings for the request combo; never a
     *                      hardcoded list in the view (PRD crédito §8).
     */
    public function montosDisponibles(Cliente $cliente): array
    {
        return $this->montosDelTramo($this->tramoActivo($cliente->ciclo));
    }

    /**
     * @return list<string>
     */
    private function montosDelTramo(TramoCredito $tramo): array
    {
        return array_map(
            fn ($monto): string => $monto->toDecimal(),
            MontosTramo::desdeRango(
                (string) $tramo->monto_min,
                (string) $tramo->monto_max,
                (int) config('credito.paso_monto'),
            ),
        );
    }

    /**
     * INV-CRE-1/2/3: a client only requests while active, apto and inside an
     * active tramo; an amount must come from the tramo combo.
     */
    public function assertSolicitable(Cliente $cliente, ?string $monto = null): TramoCredito
    {
        if ($cliente->estado !== EstadoRegistro::Activo) {
            throw new DomainException('El cliente está inactivo en cartera; no puede solicitar crédito.');
        }

        if (! $cliente->elegibilidad->isApto()) {
            throw new DomainException('El cliente es no_apto: puede seguir pagando, pero no solicitar crédito nuevo.');
        }

        $tramo = $this->tramoActivo($cliente->ciclo);

        if ($monto !== null && ! in_array($monto, $this->montosDelTramo($tramo), true)) {
            throw new DomainException('El monto no corresponde al tramo activo del cliente.');
        }

        return $tramo;
    }

    /**
     * CU-2: a manual decision records actor, date and motivo. `no_apto` keeps
     * the client in the portfolio and does not touch the cycle; `apto` by
     * decision restarts the cycle at 1 (dominio crédito §3 rows 4 and 5).
     */
    public function cambiarElegibilidad(Cliente $cliente, Elegibilidad $nueva, string $motivo, User $actor): Cliente
    {
        return DB::transaction(function () use ($cliente, $nueva, $motivo, $actor): Cliente {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);

            if (! $actor->active || ! $actor->hasAnyRole(self::DECISION_ROLES)) {
                throw new DomainException('El usuario no está autorizado para cambiar la elegibilidad.');
            }

            if (trim($motivo) === '') {
                throw new DomainException('El motivo de la decisión es obligatorio.');
            }

            $data = [
                'elegibilidad' => $nueva,
                'motivo_no_apto' => $motivo,
                'elegibilidad_por_id' => $actor->id,
                'elegibilidad_en' => now(),
            ];

            if ($nueva === Elegibilidad::Apto && $cliente->elegibilidad !== Elegibilidad::Apto) {
                $data['ciclo'] = 1;
            }

            $cliente->update($data);

            return $cliente;
        });
    }
}
