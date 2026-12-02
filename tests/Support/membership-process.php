<?php

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Models\Cliente;
use App\Models\Grupo;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'financiera_pruebas') {
    exit(2);
}

$reply = function (string $status): void {
    fwrite(STDOUT, json_encode(['status' => $status]).PHP_EOL);
    fflush(STDOUT);
};
$service = app(GrupoMembershipService::class);
$group = Grupo::findOrFail((int) $argv[2]);
$client = Cliente::findOrFail((int) $argv[3]);

try {
    if ($argv[1] === 'hold') {
        DB::beginTransaction();
        $service->addMember($group, $client);
        $reply('inserted');
        if (trim((string) fgets(STDIN)) !== 'commit') {
            DB::rollBack();
            exit(3);
        }
        DB::commit();
        $reply('committed');
    } else {
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $service->addMember($group, $client);
            $reply('joined');
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) !== 1205) {
                throw $exception;
            }
            $reply('blocked');
            if (trim((string) fgets(STDIN)) !== 'retry') {
                exit(3);
            }
            try {
                $service->addMember($group, $client);
                $reply('joined');
            } catch (DomainException) {
                $reply('rejected');
            }
        }
    }
} catch (Throwable $exception) {
    $reply($exception::class);
    exit(1);
}
