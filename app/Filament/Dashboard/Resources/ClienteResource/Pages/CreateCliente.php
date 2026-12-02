<?php

namespace App\Filament\Dashboard\Resources\ClienteResource\Pages;

use App\Aplicacion\Cartera\ClienteService;
use App\Filament\Dashboard\Resources\ClienteResource;
use DomainException;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCliente extends CreateRecord
{
    protected static string $resource = ClienteResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ClienteService::class)->create($data, Filament::auth()->user());
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['data.asesor_id' => $exception->getMessage()]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
