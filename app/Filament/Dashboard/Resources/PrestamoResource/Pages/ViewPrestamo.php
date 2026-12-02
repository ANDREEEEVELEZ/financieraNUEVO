<?php

namespace App\Filament\Dashboard\Resources\PrestamoResource\Pages;

use App\Enums\EstadoPrestamo;
use App\Filament\Dashboard\Resources\PrestamoResource;
use App\Models\Prestamo;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPrestamo extends ViewRecord
{
    protected static string $resource = PrestamoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('contrato')
                ->label('Imprimir contrato')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->url(fn (Prestamo $record): string => route('contratos.prestamos.imprimir', $record))
                ->openUrlInNewTab()
                ->visible(fn (Prestamo $record): bool => $record->estado === EstadoPrestamo::Aprobado),
        ];
    }
}
