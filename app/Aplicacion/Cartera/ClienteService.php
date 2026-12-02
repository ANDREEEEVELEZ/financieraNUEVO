<?php

namespace App\Aplicacion\Cartera;

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\GrupoCliente;
use App\Models\Persona;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class ClienteService
{
    public function create(array $data, User $user): Cliente
    {
        return DB::transaction(function () use ($data, $user): Cliente {
            if ($user->hasRole('Asesor')) {
                $advisorId = $user->asesor?->id;
                abort_if($advisorId === null, 403);
                $data['asesor_id'] = $advisorId;
            }

            // INV-CAR-10: an advisor is always required, rejected by the
            // service before any row is written, not only by the UI schema.
            if (empty($data['asesor_id'])) {
                throw new DomainException('El asesor responsable es obligatorio.');
            }

            $this->requireActiveAsesor((int) $data['asesor_id'], 'El asesor responsable no existe o está inactivo.');

            $person = Persona::create($data['persona'] ?? []);
            unset($data['persona']);
            $data['persona_id'] = $person->id;
            $data['estado'] = EstadoRegistro::Activo;
            $data['creado_por_id'] = $user->id;
            $data['asesor_desde'] = now()->toDateString();

            return Cliente::create($data);
        });
    }

    public function update(Cliente $client, array $data, User $user): Cliente
    {
        return DB::transaction(function () use ($client, $data, $user): Cliente {
            $client = Cliente::query()->lockForUpdate()->findOrFail($client->id);
            if ($user->hasRole('Asesor')) {
                // CU-5: an advisor may reassign clients of their own portfolio;
                // the alta still forces their portfolio, the edición does not.
                abort_unless($user->asesor !== null && $client->asesor_id === $user->asesor->id, 403);
            }

            if (array_key_exists('asesor_id', $data)
                && (int) $data['asesor_id'] !== $client->asesor_id
                && GrupoCliente::query()->where('cliente_id', $client->id)->whereNull('fecha_salida')->lockForUpdate()->first() !== null) {
                throw new DomainException('No se puede reasignar individualmente a un cliente con membresía vigente. Gestione la cartera desde el grupo.');
            }

            $reasignado = false;
            if (array_key_exists('asesor_id', $data) && (int) $data['asesor_id'] !== $client->asesor_id) {
                $this->requireActiveAsesor((int) $data['asesor_id'], 'El asesor destino no existe o está inactivo.');
                $data['asesor_desde'] = now()->toDateString();
                $data['asesor_asignado_por_id'] = $user->id;
                $reasignado = true;
            }

            $personData = $data['persona'] ?? [];
            unset($data['persona']);
            if ($personData !== []) {
                $client->persona?->update($personData);
            }
            $client->update($data);

            // INV-CAR-11: non-terminal loans follow the new owner; terminal
            // loans keep the advisor that closed them; asesor_origen_id never
            // changes (ADR 0007 §2.3).
            if ($reasignado) {
                $client->prestamosNoTerminales()
                    ->lockForUpdate()
                    ->update(['asesor_id' => (int) $data['asesor_id']]);
            }

            return $client;
        });
    }

    /**
     * Logical retirement (CU-6): the row survives, `estado` goes inactive and
     * the motivo is stored. Guarded by INV-CAR-6: no current membership and
     * no non-terminal loans; otherwise the portfolio must be handled first.
     */
    public function retirar(Cliente $client, string $motivo): Cliente
    {
        return DB::transaction(function () use ($client, $motivo): Cliente {
            $client = Cliente::query()->lockForUpdate()->findOrFail($client->id);

            if ($client->estado !== EstadoRegistro::Activo) {
                throw new DomainException('El cliente ya está inactivo.');
            }

            if (GrupoCliente::query()->where('cliente_id', $client->id)->whereNull('fecha_salida')->lockForUpdate()->exists()) {
                throw new DomainException('No se puede retirar un cliente con membresía vigente. Gestione su salida desde el grupo.');
            }

            if ($client->prestamosNoTerminales()->lockForUpdate()->exists()) {
                throw new DomainException('No se puede retirar un cliente con préstamos no terminales. Reasigne la cartera primero.');
            }

            $client->update([
                'estado' => EstadoRegistro::Inactivo,
                'motivo_retiro' => $motivo,
            ]);

            return $client;
        });
    }

    /**
     * The target advisor must exist and be active (CU-4/CU-5 precondition),
     * enforced by the service and not only by the form schema.
     */
    private function requireActiveAsesor(int $asesorId, string $message): void
    {
        $exists = Asesor::query()
            ->whereKey($asesorId)
            ->where('estado', EstadoRegistro::Activo->value)
            ->lockForUpdate()
            ->exists();

        if (! $exists) {
            throw new DomainException($message);
        }
    }
}
