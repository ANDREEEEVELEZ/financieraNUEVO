<?php

namespace App\Http\Controllers;

use App\Models\CuotaIndividual;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class MoraPdfController extends Controller
{
    public function exportar(Request $request)
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->hasActiveAccess(), 403);

        $query = CuotaIndividual::query()
            ->with([
                'mora',
                'participacion.prestamo.grupo',
                'participacion.cliente.persona',
            ])
            ->whereHas('mora')
            ->whereHas(
                'participacion.prestamo',
                fn (Builder $loan): Builder => $loan->visiblePorUsuario($user),
            );

        if ($request->filled('grupo')) {
            $grupo = $request->string('grupo')->toString();

            $query->whereHas('participacion.prestamo.grupo', function ($grupoQuery) use ($grupo): void {
                $grupoQuery->where('nombre', 'like', '%'.$grupo.'%');
            });
        }

        if ($request->filled('desde')) {
            $query->whereDate('fecha_vencimiento', '>=', $request->date('desde'));
        }

        if ($request->filled('hasta')) {
            $query->whereDate('fecha_vencimiento', '<=', $request->date('hasta'));
        }

        if ($request->filled('monto') && is_numeric($request->input('monto'))) {
            $monto = (string) $request->input('monto');

            $query->whereHas('mora', fn ($moraQuery) => $moraQuery->where('monto_mora', '>=', $monto));
        }

        $estado = $request->input('estado_mora');

        if ($estado === 'parcial') {
            $estado = 'parcialmente_pagada';
        }

        if (in_array($estado, ['pendiente', 'pagada', 'parcialmente_pagada'], true)) {
            $query->whereHas('mora', fn ($moraQuery) => $moraQuery->where('estado', $estado));
        }

        $cuotas_mora = $query->orderBy('fecha_vencimiento')->get();

        if ($cuotas_mora->isEmpty()) {
            $pdf = Pdf::loadHtml('<h2 style="color:#2563eb;text-align:center;margin-top:40px;">No hay registros de moras para los filtros seleccionados.</h2>');

            return $pdf->download('reporte_moras.pdf');
        }

        $pdf = Pdf::loadView('pdf.moras', compact('cuotas_mora'))
            ->setPaper('A4', 'portrait');

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();

        $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics): void {
            $text = "Pagina $pageNumber de $pageCount";
            $font = $fontMetrics->getFont('Helvetica', 'normal');
            $size = 10;
            $width = $fontMetrics->getTextWidth($text, $font, $size);
            $canvas->text(500 - $width, 820, $text, $font, $size);
        });

        return $pdf->download('reporte_moras.pdf');
    }
}
