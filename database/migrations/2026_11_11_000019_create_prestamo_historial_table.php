<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prestamo_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestamo_id')->constrained('prestamos')->restrictOnDelete();
            $table->string('desde', 20)->nullable()->collation('utf8mb4_bin');
            $table->string('hacia', 20)->collation('utf8mb4_bin');
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('motivo', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['prestamo_id', 'created_at']);
        });

        DB::statement(<<<'SQL'
            alter table prestamo_historial
                add constraint chk_prestamo_historial_desde
                    check (desde is null or desde in (
                        'pendiente', 'observado', 'aprobado', 'firmado',
                        'activo', 'finalizado', 'rechazado', 'cancelado'
                    )),
                add constraint chk_prestamo_historial_hacia
                    check (hacia in (
                        'pendiente', 'observado', 'aprobado', 'firmado',
                        'activo', 'finalizado', 'rechazado', 'cancelado'
                    ))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prestamo_historial');
    }
};
