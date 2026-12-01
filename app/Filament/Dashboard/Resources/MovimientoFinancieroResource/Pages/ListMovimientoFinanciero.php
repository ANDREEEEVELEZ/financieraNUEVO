<?php

namespace App\Filament\Dashboard\Resources\MovimientoFinancieroResource\Pages;

use App\Filament\Dashboard\Resources\MovimientoFinancieroResource;
use Filament\Resources\Pages\ListRecords;

class ListMovimientoFinanciero extends ListRecords
{
    protected static string $resource = MovimientoFinancieroResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
