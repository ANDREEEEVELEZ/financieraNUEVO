<?php

namespace Tests\Support;

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Models\Grupo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

trait GuardsTestDatabase
{
    use RefreshDatabase;

    private GrupoMembershipService $service;

    private int $productoId;

    protected function beforeRefreshingDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== 'financiera_pruebas') {
            throw new \RuntimeException(
                "GestionIntegrantesTest only runs against financiera_pruebas, got [{$database}]."
            );
        }
    }

    private function newLoan(Grupo $grupo, string $estado): int
    {
        return DB::table('prestamos')->insertGetId([
            'producto_financiero_id' => $this->productoId,
            'grupo_id' => $grupo->id,
            'cliente_id' => null,
            'asesor_id' => $grupo->asesor_id,
            'asesor_origen_id' => $grupo->asesor_id,
            'tipo' => 'grupal',
            'monto_solicitado' => 1000,
            'monto_aprobado' => null,
            'monto_final' => null,
            'tasa_interes' => 3.5,
            'tasa_mora' => 1.0,
            'frecuencia_pago' => 'mensual',
            'periodo_tasa_interes' => 'mensual',
            'numero_cuotas' => 8,
            'fecha_solicitud' => '2026-01-20',
            'estado' => $estado,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
