<?php

namespace App\Filament\Dashboard\Resources\AsesorResource\Pages;

use App\Aplicacion\Cartera\AsesorService;
use App\Filament\Dashboard\Resources\AsesorResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAsesor extends CreateRecord
{
    protected static string $resource = AsesorResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(AsesorService::class)->create($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
