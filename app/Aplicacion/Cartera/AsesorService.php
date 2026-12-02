<?php

namespace App\Aplicacion\Cartera;

use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Persona;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class AsesorService
{
    public function create(array $data): Asesor
    {
        return DB::transaction(function () use ($data): Asesor {
            $personaData = $data['persona'] ?? [];
            $userData = $data['user'] ?? [];
            unset($data['persona'], $data['user']);

            $persona = Persona::create($personaData);
            $user = User::create([
                'name' => $userData['name'],
                'email' => $userData['email'],
                // Initial credential policy (ADR 0012): a password set by
                // someone else must be changed at first login.
                'password' => $userData['password'] ?? $persona->dni,
                'active' => true,
                'must_change_password' => true,
            ]);
            $data['persona_id'] = $persona->id;
            $data['user_id'] = $user->id;
            $data['estado'] = $data['estado'] ?? EstadoRegistro::Activo;
            $data['fecha_ingreso'] = $data['fecha_ingreso'] ?? now()->toDateString();
            $asesor = Asesor::create($data);
            $this->assignRole($asesor);

            return $asesor;
        });
    }

    public function update(Asesor $asesor, array $data): Asesor
    {
        return DB::transaction(function () use ($asesor, $data): Asesor {
            $personaData = $data['persona'] ?? [];
            $userData = $data['user'] ?? [];
            // The edit path owns persona, account and advisor fields only:
            // lifecycle goes through setActive() (R1.3) and identity bindings
            // plus the dni are fixed at alta.
            unset($data['persona'], $data['user'], $data['estado'], $data['persona_id'], $data['user_id']);
            unset($personaData['dni']);

            if ($personaData !== []) {
                $asesor->persona?->update($personaData);
            }
            if ($asesor->user !== null && $userData !== []) {
                if (blank($userData['password'] ?? null)) {
                    unset($userData['password']);
                } else {
                    $userData['must_change_password'] = true;
                }
                $asesor->user->update($userData);
            }
            $asesor->update($data);

            return $asesor;
        });
    }

    public function setActive(Asesor $asesor, bool $active, bool $assignRole = false): void
    {
        DB::transaction(function () use ($asesor, $active, $assignRole): void {
            if (! $active && $asesor->grupos()->exists()) {
                throw new DomainException('El asesor todavía tiene grupos asignados. Reasígnalos a otro asesor antes de inactivarlo.');
            }

            if (! $active && $asesor->prestamosNoTerminales()->exists()) {
                throw new DomainException('El asesor tiene préstamos no terminales a su cargo. Reasigna la cartera antes de inactivarlo.');
            }

            $asesor->update(['estado' => $active ? EstadoRegistro::Activo : EstadoRegistro::Inactivo]);
            $asesor->user?->update(['active' => $active]);
            if ($assignRole) {
                $this->assignRole($asesor);
            }
        });
    }

    private function assignRole(Asesor $asesor): void
    {
        $role = Role::query()->where('name', 'Asesor')->where('guard_name', 'web')->first();
        if ($role !== null && $asesor->user !== null) {
            $asesor->user->assignRole($role);
        }
    }
}
