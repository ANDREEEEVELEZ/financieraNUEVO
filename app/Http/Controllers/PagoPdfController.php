<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PagoPdfController extends Controller
{
    public function exportar(Request $request)
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->hasActiveAccess(), 403);

        $query = Pago::query()
            ->with(['prestamo.grupo', 'prestamo.cliente.persona'])
            ->whereHas('prestamo', fn (Builder $loan): Builder => $loan->visiblePorUsuario($user));

        if ($request->filled('grupo')) {
            $grupo = $request->string('grupo')->toString();

            $query->whereHas('prestamo.grupo', function ($grupoQuery) use ($grupo): void {
                $grupoQuery->where('nombre', 'like', '%'.$grupo.'%');
            });
        }

        if ($request->filled('from')) {
            $query->whereDate('fecha_pago', '>=', $request->date('from'));
        }

        if ($request->filled('until')) {
            $query->whereDate('fecha_pago', '<=', $request->date('until'));
        }

        if (in_array($request->input('estado'), ['registrado', 'anulado'], true)) {
            $query->where('estado', $request->input('estado'));
        }

        $pagos = $query->orderByDesc('fecha_pago')->get();

        $pdf = Pdf::loadView('pdf.pagos', compact('pagos'));

        return $pdf->download('reporte_pagos.pdf');
    }
}
