<?php

namespace App\Http\Controllers;

use App\Models\Prestamo;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ContratoGrupoController extends Controller
{
    public function imprimirContratos(Request $request, Prestamo $prestamo)
    {
        $this->authorizeLoan($request, $prestamo);

        $estado = $prestamo->estado instanceof \BackedEnum
            ? $prestamo->estado->value
            : (string) $prestamo->estado;

        abort_unless($estado === 'aprobado', 403, 'Solo se pueden imprimir contratos de prestamos aprobados.');

        $prestamo->load(['participaciones' => fn ($query) => $query
            ->with(['cliente.persona', 'cuotas'])->withSum('cuotas', 'monto_total')]);
        abort_if($prestamo->participaciones->isEmpty(), 422, 'No existe una cartilla contractual definida para este préstamo.');

        $contratos = $prestamo->participaciones
            ->map(function ($participacion) use ($prestamo): array {
                $cuotas = $participacion->cuotas->sortBy('numero_cuota')->values();
                abort_if($cuotas->isEmpty(), 422, 'El contrato requiere un cronograma contractual validado.');
                $total = (string) $participacion->cuotas_sum_monto_total;

                return [
                    'cliente' => $participacion->cliente?->persona,
                    'monto' => (string) $participacion->monto_participacion,
                    'total' => $total,
                    'cuotas' => $cuotas,
                    'plazo' => $prestamo->numero_cuotas,
                    'tasa_interes' => $prestamo->tasa_interes,
                ];
            })
            ->filter(fn (array $contrato): bool => $contrato['cliente'] !== null)
            ->values();

        $pdf = Pdf::loadView('contratos.contrato', [
            'contratos' => $contratos,
            'prestamo' => $prestamo,
        ]);

        return $pdf->download('Contrato del prestamo '.$prestamo->id.'.pdf');
    }

    private function authorizeLoan(Request $request, Prestamo $prestamo): void
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $visible = Prestamo::query()
            ->visiblePorUsuario($user)
            ->whereKey($prestamo->getKey())
            ->exists();

        abort_unless($visible, 403);
    }
}
