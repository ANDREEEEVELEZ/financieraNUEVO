<?php

use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('serializes competing memberships for the same client across different groups', function (): void {
    expect(DB::connection()->getDatabaseName())->toBe('financiera_pruebas');
    expect(DB::transactionLevel())->toBe(1);
    $first = Grupo::factory()->create();
    $second = Grupo::factory()->create(['asesor_id' => $first->asesor_id]);
    $client = Cliente::factory()->create(['asesor_id' => $first->asesor_id]);
    $connection = config('database.connections.mysql');
    $environment = array_merge(getenv(), [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'financiera_pruebas',
        'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
        'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
    ]);
    $workers = [];
    $read = function (array $pipes): string {
        $line = fgets($pipes[1]);
        expect($line)->not->toBeFalse();

        return json_decode($line, true, flags: JSON_THROW_ON_ERROR)['status'];
    };
    $start = function (string $mode, int $groupId) use ($client, $environment, &$workers): array {
        $process = proc_open(
            [PHP_BINARY, base_path('tests/Support/membership-process.php'), $mode, (string) $groupId, (string) $client->id],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, base_path(), $environment,
        );
        expect(is_resource($process))->toBeTrue();
        stream_set_timeout($pipes[1], 10);
        $workers[] = [$process, $pipes];

        return $pipes;
    };

    // Child connections need committed fixtures; force a fresh schema for the next test.
    DB::commit();
    RefreshDatabaseState::$migrated = false;

    try {
        $holder = $start('hold', $first->id);
        expect($read($holder))->toBe('inserted');
        $competitor = $start('compete', $second->id);
        $result = $read($competitor);
        fwrite($holder[0], "commit\n");
        expect($read($holder))->toBe('committed');
        if ($result === 'blocked') {
            fwrite($competitor[0], "retry\n");
            expect($read($competitor))->toBe('rejected');
        }

        expect(GrupoCliente::where('cliente_id', $client->id)->whereNull('fecha_salida')->count())->toBe(1)
            ->and($result)->toBe('blocked')
            ->and(GrupoCliente::where('cliente_id', $client->id)->value('grupo_id'))->toBe($first->id)
            ->and($first->fresh()->estado->value)->toBe('activo')
            ->and($second->fresh()->estado->value)->toBe('activo');
    } finally {
        foreach ($workers as [$process, $pipes]) {
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        }
        // Restore the outer transaction expected by RefreshDatabase teardown.
        DB::beginTransaction();
    }
});
