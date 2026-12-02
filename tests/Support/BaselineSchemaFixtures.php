<?php

namespace Tests\Support;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait BaselineSchemaFixtures
{
    use RefreshDatabase;

    protected const TABLES = [
        'personas',
        'asesores',
        'clientes',
        'grupos',
        'grupo_cliente',
        'producto_financiero',
        'tramos_credito',
        'prestamos',
        'participaciones',
        'cuota_individual',
        'pagos',
        'detalles_pago',
        'moras',
        'ajuste_deuda',
        'separaciones_clientes',
        'documentos',
        'categorias',
        'movimiento_financiero',
        'prestamo_historial',
    ];

    protected const LOAN_STATES = [
        'pendiente',
        'observado',
        'aprobado',
        'firmado',
        'activo',
        'finalizado',
        'rechazado',
        'cancelado',
    ];

    protected function beforeRefreshingDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== 'financiera_pruebas') {
            throw new \RuntimeException(
                "BaselineSchemaTest only runs against financiera_pruebas, got [{$database}]."
            );
        }
    }

    protected function assertQueryFails(callable $callback, string $message = ''): void
    {
        try {
            $callback();
        } catch (QueryException $exception) {
            $this->assertContains((int) $exception->errorInfo[1], [1062, 1451, 1452, 3105, 3819], $exception->getMessage());

            return;
        }

        $this->fail($message !== '' ? $message : 'Expected the database to reject the statement.');
    }

    protected function column(string $table, string $column): object
    {
        $row = DB::selectOne(
            'select COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
               from information_schema.COLUMNS
              where TABLE_SCHEMA = database() and TABLE_NAME = ? and COLUMN_NAME = ?',
            [$table, $column]
        );

        $this->assertNotNull($row, "missing column {$table}.{$column}");

        return $row;
    }

    protected function newUser(): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Baseline User',
            'email' => 'baseline-'.Str::random(8).'@example.test',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function newAsesor(): int
    {
        return DB::table('asesores')->insertGetId([
            'persona_id' => $this->newPersona(),
            'user_id' => $this->newUser(),
            'fecha_ingreso' => '2026-01-01',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function newPersona(array $overrides = []): int
    {
        return DB::table('personas')->insertGetId(array_merge([
            'dni' => sprintf('%08d', random_int(1, 99999999)),
            'nombre' => 'Ana',
            'apellidos' => 'Perez',
            'sexo' => 'Femenino',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function newCliente(?int $personaId = null): int
    {
        return DB::table('clientes')->insertGetId([
            'persona_id' => $personaId ?? $this->newPersona(),
            'asesor_id' => $this->newAsesor(),
            'creado_por_id' => $this->newUser(),
            'asesor_desde' => '2026-01-01',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function newGrupo(array $overrides = []): int
    {
        return DB::table('grupos')->insertGetId(array_merge([
            'asesor_id' => $this->newAsesor(),
            'creado_por_id' => $this->newUser(),
            'asesor_desde' => '2026-01-01',
            'nombre' => 'Grupo '.Str::random(5),
            'fecha_registro' => '2026-01-15',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function newProducto(array $overrides = []): int
    {
        return DB::table('producto_financiero')->insertGetId(array_merge([
            'codigo' => 'PRD-'.Str::random(6),
            'nombre' => 'Grupal Emprendedor',
            'tipo' => 'grupal',
            'tasa_interes' => 3.5,
            'tasa_mora' => 1.0,
            'frecuencia_pago' => 'mensual',
            'plazo_min_cuotas' => 8,
            'plazo_max_cuotas' => 16,
            'monto_min' => 500,
            'monto_max' => 5000,
            'integrantes_min' => 4,
            'integrantes_max' => 6,
            'max_prestamos_activos_por_cliente' => 1,
            'vigencia_desde' => '2026-01-01',
            'periodo_tasa_interes' => 'semanal',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function newPrestamo(array $overrides = []): int
    {
        return DB::table('prestamos')->insertGetId(array_merge([
            'producto_financiero_id' => $this->newProducto(),
            'grupo_id' => $this->newGrupo(),
            'cliente_id' => null,
            'asesor_id' => $this->newAsesor(),
            'asesor_origen_id' => $this->newAsesor(),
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
            'estado' => 'pendiente',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function newParticipacion(int $prestamoId, ?int $clienteId = null, array $overrides = []): int
    {
        return DB::table('participaciones')->insertGetId(array_merge([
            'prestamo_id' => $prestamoId,
            'cliente_id' => $clienteId ?? $this->newCliente(),
            'monto_participacion' => 250,
            'estado' => 'activa',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function newCuota(int $participacionId, int $numero = 1, array $overrides = []): int
    {
        return DB::table('cuota_individual')->insertGetId(array_merge([
            'participacion_id' => $participacionId,
            'numero_cuota' => $numero,
            'fecha_vencimiento' => '2026-02-20',
            'monto_capital' => 100,
            'monto_interes' => 10,
            'estado' => 'pendiente',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function newPago(int $prestamoId, ?int $userId = null, array $overrides = []): int
    {
        return DB::table('pagos')->insertGetId(array_merge([
            'prestamo_id' => $prestamoId,
            'monto' => 110,
            'metodo' => 'efectivo',
            'codigo_operacion' => 'OP-'.Str::random(8),
            'fecha_pago' => '2026-02-21 10:00:00',
            'registrado_por_id' => $userId ?? $this->newUser(),
            'estado' => 'registrado',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
