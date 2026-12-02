<?php

namespace App\Filament\Dashboard\Resources\TramoCreditoResource\Pages;

use App\Filament\Dashboard\Resources\TramoCreditoResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListTramoCreditos extends ListRecords
{
    protected static string $resource = TramoCreditoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
