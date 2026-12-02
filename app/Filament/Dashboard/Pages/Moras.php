<?php

namespace App\Filament\Dashboard\Pages;

use App\Models\Asesor;
use App\Models\Mora;
use Filament\Pages\Page;

class Moras extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-exclamation-circle';

    protected static string $view = 'filament.dashboard.pages.mora';

    protected static ?string $title = 'Gestion de moras';

    protected static ?int $navigationSort = 5;

    /**
     * Read-only snapshot of persisted mora rows. This page never updates,
     * creates or recalculates mora while handling a GET request.
     */
    public function getViewData(): array
    {
        $user = request()->user();
        $query = Mora::query()->with([
            'cuotaIndividual.participacion.prestamo.grupo',
            'cuotaIndividual.participacion.cliente.persona',
        ]);

        if ($user->hasRole('Asesor')) {
            $asesorId = Asesor::query()->where('user_id', $user->id)->value('id');

            if ($asesorId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('cuotaIndividual.participacion.prestamo', function ($prestamoQuery) use ($asesorId): void {
                    $prestamoQuery->where(function ($scope) use ($asesorId): void {
                        $scope->where('asesor_id', $asesorId)
                            ->orWhereHas('grupo', fn ($grupoQuery) => $grupoQuery->where('asesor_id', $asesorId));
                    });
                });
            }
        } elseif (! $user->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            $query->whereRaw('1 = 0');
        }

        $this->aplicarFiltros($query);

        return [
            'moras' => $query->orderByDesc('fecha_calculo')->get(),
            'filtros_activos' => $this->obtenerFiltrosActivos(),
        ];
    }

    private function aplicarFiltros($query): void
    {
        if (request('grupo')) {
            $grupo = request()->string('grupo')->toString();

            $query->whereHas('cuotaIndividual.participacion.prestamo.grupo', function ($grupoQuery) use ($grupo): void {
                $grupoQuery->where('nombre', 'like', '%'.$grupo.'%');
            });
        }

        if (request('desde')) {
            $query->whereHas('cuotaIndividual', fn ($cuotaQuery) => $cuotaQuery->whereDate('fecha_vencimiento', '>=', request()->date('desde')));
        }

        if (request('hasta')) {
            $query->whereHas('cuotaIndividual', fn ($cuotaQuery) => $cuotaQuery->whereDate('fecha_vencimiento', '<=', request()->date('hasta')));
        }

        if (request('monto') && is_numeric(request('monto'))) {
            $query->where('monto_mora', '>=', (string) request('monto'));
        }

        $estado = request('estado_mora');

        if ($estado === 'parcial') {
            $estado = 'parcialmente_pagada';
        }

        if (in_array($estado, ['pendiente', 'pagada', 'parcialmente_pagada'], true)) {
            $query->where('estado', $estado);
        }
    }

    private function obtenerFiltrosActivos(): array
    {
        $filtros = [];

        if (request('grupo')) {
            $filtros[] = 'Grupo: '.request('grupo');
        }

        if (request('desde') || request('hasta')) {
            $fechas = [];
            if (request('desde')) {
                $fechas[] = 'desde '.request('desde');
            }
            if (request('hasta')) {
                $fechas[] = 'hasta '.request('hasta');
            }
            $filtros[] = 'Fechas: '.implode(' ', $fechas);
        }

        if (request('monto')) {
            $filtros[] = 'Monto minimo: S/ '.\App\Support\Money::decimal(\App\Support\Money::cents(request('monto')));
        }

        if (request('estado_mora')) {
            $estados = [
                'pendiente' => 'Pendiente',
                'pagada' => 'Pagada',
                'parcial' => 'Parcial',
                'parcialmente_pagada' => 'Parcialmente pagada',
            ];
            $filtros[] = 'Estado: '.($estados[request('estado_mora')] ?? request('estado_mora'));
        }

        return $filtros;
    }

    public function limpiarFiltros()
    {
        return redirect()->route('filament.dashboard.pages.moras');
    }
}
