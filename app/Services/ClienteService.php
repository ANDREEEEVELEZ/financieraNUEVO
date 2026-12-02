<?php

namespace App\Services;

use App\Enums\EstadoRegistro;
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
                abort_unless($user->asesor !== null && $client->asesor_id === $user->asesor->id, 403);
                $data['asesor_id'] = $client->asesor_id;
            }

            if (array_key_exists('asesor_id', $data)
                && (int) $data['asesor_id'] !== $client->asesor_id
                && GrupoCliente::query()->where('cliente_id', $client->id)->whereNull('fecha_salida')->lockForUpdate()->first() !== null) {
                throw new DomainException('No se puede reasignar individualmente a un cliente con membresía vigente. Gestione la cartera desde el grupo.');
            }

            if (array_key_exists('asesor_id', $data) && (int) $data['asesor_id'] !== $client->asesor_id) {
                $data['asesor_desde'] = now()->toDateString();
                $data['asesor_asignado_por_id'] = $user->id;
            }

            $personData = $data['persona'] ?? [];
            unset($data['persona']);
            if ($personData !== []) {
                $client->persona?->update($personData);
            }
            $client->update($data);

            return $client;
        });
    }
}
