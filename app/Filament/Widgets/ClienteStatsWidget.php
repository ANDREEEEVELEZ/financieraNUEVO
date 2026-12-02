<?php

namespace App\Filament\Widgets;

use App\Enums\EstadoRegistro;
use App\Models\Cliente;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ClienteStatsWidget extends BaseWidget
{
    protected function getStats(): array
    {
        $user = Filament::auth()->user();

        $query = $user === null
            ? Cliente::query()->whereRaw('1 = 0')
            : Cliente::query()->visiblePorUsuario($user);

        $totalClientes = (clone $query)->count();
        $clientesActivos = (clone $query)->where('estado', EstadoRegistro::Activo->value)->count();
        $clientesInactivos = (clone $query)->where('estado', EstadoRegistro::Inactivo->value)->count();

        return [
            Stat::make('Total Clientes', $totalClientes)
                ->description('Número total de clientes')
                ->color('gray'),
            Stat::make('Clientes Activos', $clientesActivos)
                ->description('Clientes en estado activo')
                ->color('success'),
            Stat::make('Clientes Inactivos', $clientesInactivos)
                ->description('Clientes en estado inactivo')
                ->color('danger'),
        ];
    }
}
