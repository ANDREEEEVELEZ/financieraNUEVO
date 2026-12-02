<?php

namespace App\Filament\Dashboard\Resources\TramoCreditoResource\Pages;

use App\Filament\Dashboard\Resources\TramoCreditoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTramoCredito extends CreateRecord
{
    protected static string $resource = TramoCreditoResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
