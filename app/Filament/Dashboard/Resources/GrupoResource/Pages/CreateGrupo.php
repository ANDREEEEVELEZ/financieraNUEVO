<?php

namespace App\Filament\Dashboard\Resources\GrupoResource\Pages;

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\GrupoResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateGrupo extends CreateRecord
{
    protected static string $resource = GrupoResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = Filament::auth()->user();
        abort_if($user === null, 403);

        if ($user?->hasRole('Asesor')) {
            $asesorId = $user->asesor?->id;

            if ($asesorId === null) {
                throw ValidationException::withMessages([
                    'asesor_id' => 'El usuario autenticado no tiene un asesor asociado.',
                ]);
            }

            $data['asesor_id'] = $asesorId;
        }

        $data['estado'] = $data['estado'] ?? EstadoRegistro::Activo;
        $data['fecha_registro'] = $data['fecha_registro'] ?? now()->toDateString();
        $data['creado_por_id'] = $user->id;
        $data['asesor_desde'] = now()->toDateString();

        return $data;
    }

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        $members = $data['clientes'];
        $leader = $data['lider_grupal'];
        unset($data['clientes'], $data['lider_grupal']);

        return app(GrupoMembershipService::class)->createGroup($data, $members, $leader);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
