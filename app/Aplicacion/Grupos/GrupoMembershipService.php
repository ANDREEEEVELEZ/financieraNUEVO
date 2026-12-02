<?php

namespace App\Aplicacion\Grupos;

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\Prestamo;
use App\Models\ProductoFinanciero;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Membership changes for a grupo and its clientes.
 *
 * Every operation runs in a transaction, preserves the membership row as
 * history, and derives member counts from the pivot instead of storing a
 * counter on grupos.
 */
class GrupoMembershipService
{
    public function activateGroup(Grupo $group, array $members, int|string $leader, ?string $entryDate = null): Grupo
    {
        return DB::transaction(function () use ($group, $members, $leader, $entryDate): Grupo {
            $group = $this->lockGroups([$group->id])->firstOrFail();
            $ids = array_map('intval', $members);
            $clients = $this->lockClients($ids);

            if ($group->estado !== EstadoRegistro::Inactivo) {
                throw new DomainException('El grupo ya está activo.');
            }
            if (count($ids) < 2 || count(array_unique($ids)) !== count($ids) || ! in_array((int) $leader, $ids, true)) {
                throw new DomainException('Seleccione al menos dos integrantes distintos y un líder entre ellos.');
            }
            if ($clients->count() !== count($ids) || $clients->contains(fn (Cliente $client): bool => $client->estado !== EstadoRegistro::Activo || $client->asesor_id !== $group->asesor_id)) {
                throw new DomainException('Seleccione integrantes activos de la cartera del grupo.');
            }
            if (GrupoCliente::query()->where('grupo_id', $group->id)->whereNull('fecha_salida')->lockForUpdate()->first() !== null) {
                throw new DomainException('El grupo conserva membresías vigentes. Revise sus integrantes antes de reactivarlo.');
            }

            // Reactivation flips the state first: addMember only accepts an
            // active group. The whole operation stays in this transaction,
            // so a failure rolls the state change back.
            $group->update(['estado' => EstadoRegistro::Activo]);

            foreach ($ids as $id) {
                $this->addMember($group, $clients->find($id), $entryDate, $id === (int) $leader ? GrupoCliente::ROL_LIDER : GrupoCliente::ROL_MIEMBRO);
            }

            return $group;
        });
    }

    public function activateGroups(array $activations): int
    {
        return DB::transaction(function () use ($activations): int {
            $groups = $this->lockGroups(array_keys($activations))->keyBy('id');
            $this->lockClients(array_merge([], ...array_column($activations, 'clientes')));

            foreach ($activations as $id => $data) {
                $group = $groups->get($id);
                if ($group === null) {
                    throw new DomainException('Uno de los grupos seleccionados ya no está disponible.');
                }
                $this->activateGroup($group, $data['clientes'], $data['lider_grupal'], $data['fecha_ingreso']);
            }

            return count($activations);
        });
    }

    /**
     * CU-1: create a group with its initial members and exactly one leader.
     *
     * The product range only applies when the group is born from a solicitud;
     * a plain panel creation carries no product and keeps the minimum of two.
     */
    public function createGroup(array $data, array $members, int|string $leader, ?ProductoFinanciero $producto = null): Grupo
    {
        return DB::transaction(function () use ($data, $members, $leader, $producto): Grupo {
            $ids = array_map('intval', $members);

            if (count($ids) < 2 || count(array_unique($ids)) !== count($ids)) {
                throw new DomainException('El grupo requiere al menos 2 integrantes distintos.');
            }

            if (! in_array((int) $leader, $ids, true)) {
                throw new DomainException('El líder grupal debe ser uno de los integrantes seleccionados.');
            }

            if ($producto !== null && $producto->tipo !== 'grupal') {
                throw new DomainException('El producto de un grupo debe ser de tipo grupal.');
            }

            if ($producto !== null) {
                $min = (int) $producto->integrantes_min;
                $max = (int) $producto->integrantes_max;

                if (count($ids) < $min || count($ids) > $max) {
                    throw new DomainException("El producto exige entre {$min} y {$max} integrantes.");
                }
            }

            $asesorId = (int) ($data['asesor_id'] ?? 0);
            $asesorActivo = Asesor::query()
                ->whereKey($asesorId)
                ->where('estado', EstadoRegistro::Activo->value)
                ->lockForUpdate()
                ->exists();

            if ($asesorId === 0 || ! $asesorActivo) {
                throw new DomainException('El asesor asignado no existe o está inactivo.');
            }

            // Transition "crear" always births an active group (dominio §3
            // row 1): estado never comes from the request.
            $data['estado'] = EstadoRegistro::Activo->value;

            $grupo = Grupo::create($data);
            $this->lockClients($ids);
            foreach ($ids as $member) {
                $this->addMember(
                    $grupo,
                    Cliente::findOrFail($member),
                    $grupo->fecha_registro?->toDateString(),
                    $member === (int) $leader ? GrupoCliente::ROL_LIDER : GrupoCliente::ROL_MIEMBRO,
                );
            }

            return $grupo;
        });
    }

    public function retireGroup(Grupo $grupo): bool
    {
        return DB::transaction(function () use ($grupo): bool {
            $grupo = $this->lockGroups([$grupo->id])->firstOrFail();
            if ($grupo->estado !== EstadoRegistro::Activo) {
                return false;
            }

            $members = $this->lockCurrentClients($grupo)->sortBy(fn (Cliente $client): int => $this->currentMembership($grupo, $client)?->isLeader() ? 1 : 0);

            foreach ($members as $member) {
                $this->removeMember($grupo, $member);
            }

            $grupo->update(['estado' => EstadoRegistro::Inactivo]);

            return true;
        });
    }

    public function updateGroup(Grupo $grupo, array $data, ?User $actor = null): Grupo
    {
        return DB::transaction(function () use ($grupo, $data, $actor): Grupo {
            $grupo = $this->lockGroups([$grupo->id])->firstOrFail();
            // Lifecycle is a guarded transition (activateGroup/retireGroup);
            // an ordinary edit never writes estado.
            unset($data['estado']);
            $advisorId = $data['asesor_id'] ?? $grupo->asesor_id;
            unset($data['asesor_id']);
            $grupo->update($data);

            if ($advisorId !== null && (int) $advisorId !== $grupo->asesor_id) {
                $this->changeAdvisor($grupo, (int) $advisorId, $actor);
            }

            return $grupo->refresh();
        });
    }

    public function changeAdvisor(Grupo $grupo, int $asesorId, ?User $actor = null): void
    {
        DB::transaction(function () use ($grupo, $asesorId, $actor): void {
            $grupo = $this->lockGroups([$grupo->id])->firstOrFail();
            $members = $this->lockCurrentClients($grupo);

            $destinoExiste = Asesor::query()
                ->whereKey($asesorId)
                ->where('estado', EstadoRegistro::Activo->value)
                ->lockForUpdate()
                ->exists();

            if (! $destinoExiste) {
                throw new DomainException('El asesor destino no existe o está inactivo.');
            }

            $assignment = [
                'asesor_id' => $asesorId,
                'asesor_desde' => now()->toDateString(),
                'asesor_asignado_por_id' => $actor?->id,
            ];
            $grupo->update($assignment);

            // INV-CAR-11 (dominio §3 row 9): the group's non-terminal loans
            // follow the new owner, as does each current member with their own
            // non-terminal loans. Terminal loans keep their closing advisor and
            // asesor_origen_id never changes (ADR 0007 §2.3).
            Prestamo::query()
                ->where('grupo_id', $grupo->id)
                ->whereIn('estado', Grupo::estadosPrestamoNoTerminales())
                ->lockForUpdate()
                ->update(['asesor_id' => $asesorId]);

            $members->each(function (Cliente $cliente) use ($assignment, $asesorId): void {
                $cliente->update($assignment);
                $cliente->prestamosNoTerminales()
                    ->lockForUpdate()
                    ->update(['asesor_id' => $asesorId]);
            });
        });
    }

    public function addMember(
        Grupo $grupo,
        Cliente $cliente,
        ?string $fechaIngreso = null,
        ?string $rol = null,
    ): GrupoCliente {
        return DB::transaction(function () use ($grupo, $cliente, $fechaIngreso, $rol): GrupoCliente {
            $grupo = $this->lockGroups([$grupo->id])->firstOrFail();
            $cliente = $this->lockClients([$cliente->id])->firstOrFail();
            if ($grupo->estado !== EstadoRegistro::Activo) {
                throw new DomainException('No se puede modificar la composición de un grupo inactivo.');
            }
            if ($cliente->estado !== EstadoRegistro::Activo || $cliente->asesor_id !== $grupo->asesor_id) {
                throw new DomainException('Seleccione integrantes activos de la cartera del grupo.');
            }

            if ($this->currentMembership($grupo, $cliente) !== null) {
                throw new DomainException('El cliente ya pertenece a este grupo.');
            }

            if ($this->activeMembershipFor($cliente) !== null) {
                throw new DomainException('El cliente ya pertenece a un grupo activo.');
            }

            if ($grupo->tienePrestamosNoTerminados()) {
                throw new DomainException('No se puede agregar integrantes a un grupo con préstamos activos.');
            }

            return GrupoCliente::create([
                'grupo_id' => $grupo->id,
                'cliente_id' => $cliente->id,
                'rol' => $rol ?? GrupoCliente::ROL_MIEMBRO,
                'fecha_ingreso' => $fechaIngreso ?? now()->toDateString(),
                'fecha_salida' => null,
                'estado' => EstadoRegistro::Activo,
            ]);
        });
    }

    public function removeMembers(Grupo $grupo, array $clientIds, ?string $departureDate = null): void
    {
        DB::transaction(function () use ($grupo, $clientIds, $departureDate): void {
            $grupo = $this->lockGroups([$grupo->id])->firstOrFail();
            $this->lockClients($clientIds);
            foreach ($clientIds as $clientId) {
                $this->removeMember($grupo, Cliente::findOrFail($clientId), $departureDate);
            }
        });
    }

    public function removeMember(Grupo $grupo, Cliente $cliente, ?string $fechaSalida = null): GrupoCliente
    {
        return DB::transaction(function () use ($grupo, $cliente, $fechaSalida): GrupoCliente {
            $grupo = $this->lockGroups([$grupo->id])->firstOrFail();
            $cliente = $this->lockClients([$cliente->id])->firstOrFail();
            if ($grupo->estado !== EstadoRegistro::Activo) {
                throw new DomainException('No se puede modificar la composición de un grupo inactivo.');
            }
            if ($grupo->tienePrestamosNoTerminados()) {
                throw new DomainException('No se puede remover integrantes de un grupo con préstamos activos.');
            }

            $membership = $this->currentMembership($grupo, $cliente);

            if ($membership === null) {
                throw new DomainException('El cliente no pertenece a este grupo o ya fue removido.');
            }

            if ($membership->isLeader() && $this->hasOtherCurrentMembers($grupo, $cliente)) {
                throw new DomainException('No se puede remover al líder grupal. Primero debe asignar un nuevo líder.');
            }

            $membership->fill([
                'fecha_salida' => $this->departureDate($membership, $fechaSalida),
                'estado' => EstadoRegistro::Inactivo,
            ])->save();

            $this->deactivateGroupIfEmpty($grupo);

            return $membership;
        });
    }

    public function transferMember(
        Grupo $origen,
        Grupo $destino,
        Cliente $cliente,
        ?string $fechaSalida = null,
        ?User $actor = null,
    ): GrupoCliente {
        return DB::transaction(function () use ($origen, $destino, $cliente, $fechaSalida, $actor): GrupoCliente {
            $groups = $this->lockGroups([$origen->id, $destino->id])->keyBy('id');
            $origen = $groups->get($origen->id);
            $destino = $groups->get($destino->id);
            $cliente = $this->lockClients([$cliente->id])->firstOrFail();
            if ($origen->is($destino)) {
                throw new DomainException('El grupo destino debe ser distinto del grupo origen.');
            }

            if ($origen->estado !== EstadoRegistro::Activo) {
                throw new DomainException('No se puede transferir integrantes de un grupo inactivo.');
            }

            if ($destino->estado !== EstadoRegistro::Activo) {
                throw new DomainException('No se puede transferir integrantes a un grupo inactivo.');
            }

            if ($origen->tienePrestamosNoTerminados()) {
                throw new DomainException('No se puede transferir integrantes de un grupo con préstamos activos.');
            }

            if ($destino->tienePrestamosNoTerminados()) {
                throw new DomainException('No se puede agregar integrantes a un grupo con préstamos activos.');
            }

            $membership = $this->currentMembership($origen, $cliente);

            if ($membership === null) {
                throw new DomainException('El cliente no pertenece a este grupo o ya fue removido.');
            }

            if ($membership->isLeader() && $this->hasOtherCurrentMembers($origen, $cliente)) {
                throw new DomainException('No se puede transferir al líder grupal sin antes asignar un nuevo líder.');
            }

            if ($this->currentMembership($destino, $cliente) !== null) {
                throw new DomainException('El cliente ya pertenece activamente al grupo destino.');
            }

            $fechaTransferencia = $this->departureDate($membership, $fechaSalida);

            $membership->fill([
                'fecha_salida' => $fechaTransferencia,
                'estado' => EstadoRegistro::Inactivo,
            ])->save();

            $newMembership = GrupoCliente::create([
                'grupo_id' => $destino->id,
                'cliente_id' => $cliente->id,
                'rol' => GrupoCliente::ROL_MIEMBRO,
                'fecha_ingreso' => $fechaTransferencia,
                'fecha_salida' => null,
                'estado' => EstadoRegistro::Activo,
            ]);

            // The transfer may change the client's owner (ADR 0007 §2.3): the
            // assignment is recorded with date and actor, and the client's
            // non-terminal loans follow the new owner (INV-CAR-11).
            if ($cliente->asesor_id !== $destino->asesor_id) {
                $cliente->fill([
                    'asesor_id' => $destino->asesor_id,
                    'asesor_desde' => now()->toDateString(),
                    'asesor_asignado_por_id' => $actor?->id,
                ])->save();
                $cliente->prestamosNoTerminales()
                    ->lockForUpdate()
                    ->update(['asesor_id' => $destino->asesor_id]);
            }

            $this->deactivateGroupIfEmpty($origen);

            return $newMembership;
        });
    }

    private function currentMembership(Grupo $grupo, Cliente $cliente): ?GrupoCliente
    {
        return GrupoCliente::query()
            ->where('grupo_id', $grupo->id)
            ->where('cliente_id', $cliente->id)
            ->whereNull('fecha_salida')
            ->lockForUpdate()
            ->first();
    }

    private function activeMembershipFor(Cliente $cliente): ?GrupoCliente
    {
        return GrupoCliente::query()
            ->where('cliente_id', $cliente->id)
            ->whereNull('fecha_salida')
            ->lockForUpdate()
            ->first();
    }

    private function hasOtherCurrentMembers(Grupo $grupo, Cliente $cliente): bool
    {
        return GrupoCliente::query()->where('grupo_id', $grupo->id)
            ->where('cliente_id', '!=', $cliente->id)->whereNull('fecha_salida')->lockForUpdate()->first() !== null;
    }

    private function deactivateGroupIfEmpty(Grupo $grupo): void
    {
        if (GrupoCliente::query()->where('grupo_id', $grupo->id)->whereNull('fecha_salida')->lockForUpdate()->first() !== null) {
            return;
        }

        if ($grupo->estado === EstadoRegistro::Inactivo) {
            return;
        }

        $grupo->estado = EstadoRegistro::Inactivo;
        $grupo->save();
    }

    private function lockGroups(array $ids): Collection
    {
        return Grupo::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }

    private function lockClients(array $ids): Collection
    {
        return Cliente::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }

    private function lockCurrentClients(Grupo $group): Collection
    {
        $ids = GrupoCliente::query()->where('grupo_id', $group->id)->whereNull('fecha_salida')->pluck('cliente_id')->all();
        $clients = $this->lockClients($ids);
        $currentIds = GrupoCliente::query()->where('grupo_id', $group->id)->whereNull('fecha_salida')
            ->lockForUpdate()->pluck('cliente_id')->all();

        if (array_diff($currentIds, $clients->modelKeys()) !== []) {
            throw new DomainException('Las membresías cambiaron. Actualice el grupo y vuelva a intentarlo.');
        }

        return $clients->whereIn('id', $currentIds);
    }

    private function departureDate(GrupoCliente $membership, ?string $date): string
    {
        $departure = Carbon::parse($date ?? now()->toDateString())->startOfDay();
        if ($departure->lt($membership->fecha_ingreso)) {
            throw new DomainException('La fecha de salida no puede ser anterior a la fecha de ingreso.');
        }

        return $departure->toDateString();
    }
}
