<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('runs only against the dedicated test database', function (): void {
    $this->assertSame('financiera_pruebas', DB::connection()->getDatabaseName());
});

it('preserves user audit references under the id naming convention', function (): void {
    foreach ([
        ['pagos', 'registrado_por_id', 'registrado_por'],
        ['ajuste_deuda', 'creado_por_id', 'creado_por'],
        ['separaciones_clientes', 'ejecutado_por_id', 'ejecutado_por'],
        ['documentos', 'subido_por_id', 'subido_por'],
        ['movimiento_financiero', 'creado_por_id', 'creado_por'],
    ] as [$table, $column, $legacy]) {
        $this->assertTrue(Schema::hasColumn($table, $column), "missing audit reference {$table}.{$column}");
        $this->assertFalse(Schema::hasColumn($table, $legacy));
        $this->assertSame(1, DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->where('REFERENCED_TABLE_NAME', 'users')
            ->count());
    }

    $actorId = $this->newUser();
    $paymentId = $this->newPago($this->newPrestamo(), $actorId);

    $this->assertSame($actorId, (int) DB::table('pagos')->where('id', $paymentId)->value('registrado_por_id'));
});

it('creates the eighteen domain tables and retires the obsolete ones', function (): void {
    foreach ($this::TABLES as $table) {
        $this->assertTrue(Schema::hasTable($table), "missing table {$table}");
    }

    foreach (['cuotas_grupales', 'consultas_asistente', 'prestamo_individual', 'ingresos', 'egresos', 'subcategorias', 'audit_logs'] as $retired) {
        $this->assertFalse(Schema::hasTable($retired), "table {$retired} should not exist");
    }

    foreach (['users', 'sessions', 'cache', 'jobs', 'permissions', 'roles'] as $framework) {
        $this->assertTrue(Schema::hasTable($framework), "framework table {$framework} is missing");
    }

    $view = DB::selectOne(
        "select count(*) as total from information_schema.VIEWS where TABLE_SCHEMA = database() and TABLE_NAME = 'v_cuotas_grupales'"
    );

    $this->assertSame(1, (int) $view->total);
});

it('keeps active on the original users migration with a true default', function (): void {
    $column = $this->column('users', 'active');

    $this->assertSame('tinyint(1)', $column->COLUMN_TYPE);
    $this->assertSame('1', $column->COLUMN_DEFAULT);

    $id = $this->newUser();

    $this->assertSame(1, (int) DB::table('users')->where('id', $id)->value('active'));
});

it('puts estado on every domain table except append only loan history', function (): void {
    foreach (array_diff($this::TABLES, ['prestamo_historial']) as $table) {
        $this->assertTrue(Schema::hasColumn($table, 'estado'), "{$table} needs estado");
    }

    $this->assertFalse(Schema::hasColumn('prestamo_historial', 'estado'));
});

it('enforces exactly one owner per loan in the database', function (): void {
    $insert = fn (array $overrides) => DB::table('prestamos')->insert(array_merge([
        'producto_financiero_id' => $this->newProducto($overrides['tipo'] === 'individual' ? [
            'tipo' => 'individual',
            'integrantes_min' => null,
            'integrantes_max' => null,
        ] : []),
        'monto_solicitado' => 1000,
        'tasa_interes' => 3.5,
        'tasa_mora' => 1.0,
        'frecuencia_pago' => 'mensual',
        'numero_cuotas' => 8,
        'fecha_solicitud' => '2026-01-20',
        'estado' => 'pendiente',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    $this->assertQueryFails(fn () => $insert(['tipo' => 'grupal', 'grupo_id' => null, 'cliente_id' => null]));
    $this->assertQueryFails(fn () => $insert(['tipo' => 'grupal', 'grupo_id' => $this->newGrupo(), 'cliente_id' => $this->newCliente()]));
    $this->assertQueryFails(fn () => $insert(['tipo' => 'individual', 'grupo_id' => $this->newGrupo(), 'cliente_id' => null]));

    $this->assertTrue($insert(['tipo' => 'grupal', 'grupo_id' => $this->newGrupo(), 'cliente_id' => null]));
    $this->assertTrue($insert(['tipo' => 'individual', 'grupo_id' => null, 'cliente_id' => $this->newCliente()]));
});

it('accepts exactly the eight approved loan states', function (): void {
    foreach ($this::LOAN_STATES as $state) {
        $this->assertIsInt($this->newPrestamo(['estado' => $state]), "state {$state} should be accepted");
    }

    foreach (['pagado', 'corregido', 'en_mora', 'Pendiente'] as $invalid) {
        $this->assertQueryFails(fn () => $this->newPrestamo(['estado' => $invalid]), "state {$invalid} should be rejected");
    }
});

it('keeps final approved and requested amounts null safe and monotonic', function (): void {
    $this->assertQueryFails(fn () => $this->newPrestamo([
        'monto_solicitado' => 1000,
        'monto_aprobado' => 900,
        'monto_final' => 901,
    ]));

    $this->assertQueryFails(fn () => $this->newPrestamo([
        'monto_solicitado' => 1000,
        'monto_aprobado' => 1001,
        'monto_final' => null,
    ]));

    $this->assertQueryFails(fn () => $this->newPrestamo([
        'monto_solicitado' => 0,
        'monto_aprobado' => null,
        'monto_final' => null,
    ]));

    $this->assertQueryFails(fn () => $this->newPrestamo([
        'monto_solicitado' => 1000,
        'monto_aprobado' => 900,
        'monto_final' => 0,
    ]));

    $this->assertIsInt($this->newPrestamo([
        'monto_solicitado' => 1000,
        'monto_aprobado' => 900,
        'monto_final' => 850,
    ]));

    $this->assertIsInt($this->newPrestamo([
        'monto_solicitado' => 1000,
        'monto_aprobado' => null,
        'monto_final' => null,
    ]));
});

it('enforces sensible product plazo monto and integrantes ranges', function (): void {
    $this->assertQueryFails(fn () => $this->newProducto(['plazo_min_cuotas' => 16, 'plazo_max_cuotas' => 8]));
    $this->assertQueryFails(fn () => $this->newProducto(['monto_min' => 5000, 'monto_max' => 500]));
    $this->assertQueryFails(fn () => $this->newProducto(['integrantes_min' => 6, 'integrantes_max' => 4]));
    $this->assertQueryFails(fn () => $this->newProducto(['tipo' => 'individual']));

    $this->assertIsInt($this->newProducto([
        'tipo' => 'individual',
        'integrantes_min' => null,
        'integrantes_max' => null,
    ]));

    $this->assertIsInt($this->newProducto());
});

it('stores every money column as decimal 12 2', function (): void {
    $money = [
        'producto_financiero' => ['monto_min', 'monto_max'],
        'prestamos' => ['monto_solicitado', 'monto_aprobado', 'monto_final'],
        'participaciones' => ['monto_participacion'],
        'cuota_individual' => ['monto_capital', 'monto_interes', 'monto_total'],
        'pagos' => ['monto'],
        'detalles_pago' => ['monto_capital', 'monto_interes', 'monto_mora'],
        'moras' => ['monto_mora'],
        'ajuste_deuda' => ['monto'],
        'separaciones_clientes' => ['deuda_congelada', 'penalizacion'],
        'movimiento_financiero' => ['monto'],
    ];

    foreach ($money as $table => $columns) {
        foreach ($columns as $column) {
            $this->assertSame(
                'decimal(12,2)',
                $this->column($table, $column)->COLUMN_TYPE,
                "{$table}.{$column}"
            );
        }
    }
});

it('derives the installment total from capital plus interest', function (): void {
    $cuotaId = $this->newCuota($this->newParticipacion($this->newPrestamo()), 1, [
        'monto_capital' => '100.50',
        'monto_interes' => '20.25',
    ]);

    $cuota = DB::table('cuota_individual')->where('id', $cuotaId)->first();

    $this->assertSame('120.75', $cuota->monto_total);
    $this->assertStringContainsString(
        'STORED GENERATED',
        $this->column('cuota_individual', 'monto_total')->EXTRA
    );

    $this->assertQueryFails(fn () => $this->newCuota(
        $this->newParticipacion($this->newPrestamo()),
        2,
        ['monto_total' => 500]
    ));
});

it('hangs installments off participaciones with a unique number per participation', function (): void {
    $this->assertTrue(Schema::hasColumn('cuota_individual', 'participacion_id'));
    $this->assertFalse(Schema::hasColumn('cuota_individual', 'prestamo_id'));

    $participacionId = $this->newParticipacion($this->newPrestamo());

    $this->assertIsInt($this->newCuota($participacionId, 1));
    $this->assertQueryFails(fn () => $this->newCuota($participacionId, 1));
});

it('keeps one participation per client and loan', function (): void {
    $prestamoId = $this->newPrestamo();
    $clienteId = $this->newCliente();

    $this->assertIsInt($this->newParticipacion($prestamoId, $clienteId));
    $this->assertQueryFails(fn () => $this->newParticipacion($prestamoId, $clienteId));
});

it('rejects negative payment components and duplicate distribution lines', function (): void {
    $prestamoId = $this->newPrestamo();
    $pagoId = $this->newPago($prestamoId);
    $cuotaId = $this->newCuota($this->newParticipacion($prestamoId));

    $detail = fn (array $overrides = []) => DB::table('detalles_pago')->insert(array_merge([
        'pago_id' => $pagoId,
        'cuota_individual_id' => $cuotaId,
        'monto_capital' => 90,
        'monto_interes' => 10,
        'monto_mora' => 0,
        'estado' => 'activo',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    $this->assertQueryFails(fn () => $detail(['monto_capital' => -1]));
    $this->assertQueryFails(fn () => $detail(['monto_interes' => '-0.01']));
    $this->assertQueryFails(fn () => $detail(['monto_mora' => -5]));

    $this->assertTrue($detail());
    $this->assertQueryFails(fn () => $detail());
});

it('keeps a single current mora accrual per installment', function (): void {
    $cuotaId = $this->newCuota($this->newParticipacion($this->newPrestamo()));

    $mora = fn (array $overrides = []) => DB::table('moras')->insert(array_merge([
        'cuota_individual_id' => $cuotaId,
        'dias_atraso' => 10,
        'monto_mora' => 15,
        'fecha_calculo' => '2026-03-02',
        'estado' => 'pendiente',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));

    $this->assertTrue($mora());
    $this->assertQueryFails(fn () => $mora());

    $this->assertQueryFails(fn () => DB::table('moras')->insert([
        'cuota_individual_id' => $this->newCuota($this->newParticipacion($this->newPrestamo())),
        'dias_atraso' => 5,
        'monto_mora' => -1,
        'fecha_calculo' => '2026-03-02',
        'estado' => 'pendiente',
        'created_at' => now(),
        'updated_at' => now(),
    ]));
});

it('restricts deletion of referenced domain rows', function (): void {
    $userId = $this->newUser();
    $prestamoId = $this->newPrestamo();
    $this->newPago($prestamoId, $userId);

    $grupoId = DB::table('prestamos')->where('id', $prestamoId)->value('grupo_id');
    $this->assertQueryFails(fn () => DB::table('grupos')->where('id', $grupoId)->delete());

    $clienteId = DB::table('participaciones')->where('prestamo_id', $prestamoId)->value('cliente_id');

    if ($clienteId === null) {
        $clienteId = $this->newCliente();
        $this->newParticipacion($prestamoId, $clienteId);
    }

    $personaId = DB::table('clientes')->where('id', $clienteId)->value('persona_id');
    $this->assertQueryFails(fn () => DB::table('personas')->where('id', $personaId)->delete());
    $this->assertQueryFails(fn () => DB::table('users')->where('id', $userId)->delete());
});

it('aggregates group installments without fan out', function (): void {
    $prestamoId = $this->newPrestamo();
    $clienteA = $this->newCliente();
    $clienteB = $this->newCliente();

    foreach ([$clienteA, $clienteB] as $clienteId) {
        $participacionId = $this->newParticipacion($prestamoId, $clienteId);

        $this->newCuota($participacionId, 1, ['fecha_vencimiento' => '2026-02-20']);
        $this->newCuota($participacionId, 2, ['fecha_vencimiento' => '2026-03-20']);
    }

    $clienteIndividual = $this->newCliente();
    $individual = $this->newPrestamo([
        'tipo' => 'individual',
        'grupo_id' => null,
        'cliente_id' => $clienteIndividual,
        'producto_financiero_id' => $this->newProducto([
            'tipo' => 'individual',
            'integrantes_min' => null,
            'integrantes_max' => null,
        ]),
    ]);
    $this->newCuota($this->newParticipacion($individual, $clienteIndividual), 1);

    $rows = DB::table('v_cuotas_grupales')
        ->where('prestamo_id', $prestamoId)
        ->orderBy('numero_cuota')
        ->get();

    $this->assertCount(2, $rows);
    $this->assertSame(1, (int) $rows[0]->numero_cuota);
    $this->assertSame(2, (int) $rows[0]->integrantes);
    $this->assertSame('200.00', $rows[0]->monto_capital);
    $this->assertSame('20.00', $rows[0]->monto_interes);
    $this->assertSame('220.00', $rows[0]->monto_total);
    $this->assertSame('200.00', $rows[0]->saldo_capital);
    $this->assertSame('20.00', $rows[0]->saldo_interes);
    $this->assertSame('220.00', $rows[0]->saldo_total);
    $this->assertSame(2, (int) $rows[1]->numero_cuota);
    $this->assertSame('220.00', $rows[1]->monto_total);

    $this->assertSame(0, DB::table('v_cuotas_grupales')->where('prestamo_id', $individual)->count());
});

it('nets only active payment details from a registered payment and keeps mora out of the saldo', function (): void {
    $prestamoId = $this->newPrestamo();
    $cuotaId = $this->newCuota($this->newParticipacion($prestamoId), 1, [
        'monto_capital' => 100,
        'monto_interes' => 10,
    ]);

    DB::table('detalles_pago')->insert([
        'pago_id' => $this->newPago($prestamoId, null, ['monto' => 60]),
        'cuota_individual_id' => $cuotaId,
        'monto_capital' => 50,
        'monto_interes' => 10,
        'monto_mora' => 0,
        'estado' => 'activo',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('detalles_pago')->insert([
        'pago_id' => $this->newPago($prestamoId, null, ['monto' => 25, 'estado' => 'anulado']),
        'cuota_individual_id' => $cuotaId,
        'monto_capital' => 25,
        'monto_interes' => 0,
        'monto_mora' => 0,
        'estado' => 'activo',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('detalles_pago')->insert([
        'pago_id' => $this->newPago($prestamoId, null, ['monto' => 25]),
        'cuota_individual_id' => $cuotaId,
        'monto_capital' => 25,
        'monto_interes' => 0,
        'monto_mora' => 0,
        'estado' => 'anulado',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('moras')->insert([
        'cuota_individual_id' => $cuotaId,
        'dias_atraso' => 30,
        'monto_mora' => 99,
        'fecha_calculo' => '2026-03-10',
        'estado' => 'pendiente',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('v_cuotas_grupales')->where('prestamo_id', $prestamoId)->first();

    $this->assertSame('50.00', $row->pagado_capital);
    $this->assertSame('10.00', $row->pagado_interes);
    $this->assertSame('50.00', $row->saldo_capital);
    $this->assertSame('0.00', $row->saldo_interes);
    $this->assertSame('50.00', $row->saldo_total);
    $this->assertSame('parcial', $row->estado);
});

it('rejects a loan whose type does not match its product', function (): void {
    $productoId = $this->newProducto([
        'tipo' => 'individual',
        'integrantes_min' => null,
        'integrantes_max' => null,
    ]);

    $this->assertQueryFails(fn () => $this->newPrestamo(['producto_financiero_id' => $productoId]));
});

it('rejects invalid or mixed case states used by the payment projection', function (): void {
    $prestamoId = $this->newPrestamo();
    $cuotaId = $this->newCuota($this->newParticipacion($prestamoId));
    $pagoId = $this->newPago($prestamoId);
    $detalleId = DB::table('detalles_pago')->insertGetId([
        'pago_id' => $pagoId,
        'cuota_individual_id' => $cuotaId,
        'monto_capital' => '10.00',
        'monto_interes' => '0.00',
        'monto_mora' => '0.00',
        'estado' => 'activo',
    ]);

    foreach (['pagado', 'Pendiente', 'en_mora'] as $invalid) {
        $this->assertQueryFails(fn () => DB::table('cuota_individual')->where('id', $cuotaId)->update(['estado' => $invalid]));
    }

    foreach (['Registrado', 'pagado'] as $invalid) {
        $this->assertQueryFails(fn () => DB::table('pagos')->where('id', $pagoId)->update(['estado' => $invalid]));
    }

    foreach (['Activo', 'reversado'] as $invalid) {
        $this->assertQueryFails(fn () => DB::table('detalles_pago')->where('id', $detalleId)->update(['estado' => $invalid]));
    }
});

it('derives a fully paid group installment from cash instead of a stale quota state', function (): void {
    $prestamoId = $this->newPrestamo();
    $cuotaId = $this->newCuota($this->newParticipacion($prestamoId));
    DB::table('detalles_pago')->insert([
        'pago_id' => $this->newPago($prestamoId),
        'cuota_individual_id' => $cuotaId,
        'monto_capital' => '100.00',
        'monto_interes' => '10.00',
        'monto_mora' => '0.00',
        'estado' => 'activo',
    ]);

    $row = DB::table('v_cuotas_grupales')->where('prestamo_id', $prestamoId)->first();

    $this->assertSame('0.00', $row->saldo_total);
    $this->assertSame('pagada', $row->estado);
    $this->assertSame(1, (int) $row->cuotas_cerradas);
});

it('counts only outstanding overdue installments in the group state', function (
    string $paidCapital,
    string $paidInterest,
    string $receiptAmount,
    string $expectedState,
    string $expectedBalance,
    int $closedCount,
): void {
    $loanId = $this->newPrestamo();
    $overdueId = $this->newCuota($this->newParticipacion($loanId), 1, [
        'estado' => 'vencida',
        'fecha_vencimiento' => '2026-02-20',
    ]);
    $this->newCuota($this->newParticipacion($loanId), 1, [
        'estado' => 'pendiente',
        'fecha_vencimiento' => '2026-03-20',
    ]);
    DB::table('detalles_pago')->insert([
        'pago_id' => $this->newPago($loanId, null, ['monto' => $receiptAmount]),
        'cuota_individual_id' => $overdueId,
        'monto_capital' => $paidCapital,
        'monto_interes' => $paidInterest,
        'monto_mora' => '0.00',
        'estado' => 'activo',
    ]);

    $row = DB::table('v_cuotas_grupales')->where('prestamo_id', $loanId)->sole();

    $this->assertSame($expectedState, $row->estado);
    $this->assertSame($expectedBalance, $row->saldo_total);
    $this->assertSame($closedCount, (int) $row->cuotas_cerradas);
    $this->assertSame(2, (int) $row->integrantes);
})->with([
    'paid quota with stale overdue state' => ['100.00', '10.00', '110.00', 'parcial', '110.00', 1],
    'overdue quota with an outstanding balance' => ['50.00', '5.00', '55.00', 'vencida', '165.00', 0],
]);

it('distinguishes full condonation from cash in the group projection', function (): void {
    $prestamoId = $this->newPrestamo();
    $this->newCuota($this->newParticipacion($prestamoId), 1, ['estado' => 'cancelada']);

    $row = DB::table('v_cuotas_grupales')->where('prestamo_id', $prestamoId)->first();

    $this->assertSame('0.00', $row->saldo_total);
    $this->assertSame('0.00', $row->pagado_capital);
    $this->assertSame('0.00', $row->pagado_interes);
    $this->assertSame('100.00', $row->condonado_capital);
    $this->assertSame('10.00', $row->condonado_interes);
    $this->assertSame('cancelada', $row->estado);
});

it('keeps one group installment when participant due dates differ', function (): void {
    $prestamoId = $this->newPrestamo();
    $this->newCuota($this->newParticipacion($prestamoId), 1, ['fecha_vencimiento' => '2026-02-20']);
    $this->newCuota($this->newParticipacion($prestamoId), 1, ['fecha_vencimiento' => '2026-02-21']);

    $rows = DB::table('v_cuotas_grupales')->where('prestamo_id', $prestamoId)->get();

    $this->assertCount(1, $rows);
    $this->assertSame(2, (int) $rows[0]->integrantes);
    $this->assertSame('2026-02-20', $rows[0]->fecha_vencimiento);
    $this->assertSame('220.00', $rows[0]->saldo_total);
});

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
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function newGrupo(array $overrides = []): int
    {
        return DB::table('grupos')->insertGetId(array_merge([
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
            'estado' => 'vigente',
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
            'tipo' => 'grupal',
            'monto_solicitado' => 1000,
            'monto_aprobado' => null,
            'monto_final' => null,
            'tasa_interes' => 3.5,
            'tasa_mora' => 1.0,
            'frecuencia_pago' => 'mensual',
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

pest()->use(BaselineSchemaFixtures::class);
