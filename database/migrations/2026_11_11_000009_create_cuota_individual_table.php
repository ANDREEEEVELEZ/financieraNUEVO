<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuota_individual', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participacion_id')->constrained('participaciones')->restrictOnDelete();
            $table->unsignedSmallInteger('numero_cuota');
            $table->date('fecha_vencimiento');
            $table->decimal('monto_capital', 12, 2);
            $table->decimal('monto_interes', 12, 2);
            $table->decimal('monto_total', 12, 2)->storedAs('monto_capital + monto_interes');
            $table->string('estado', 20)->collation('utf8mb4_bin')->default('pendiente');
            $table->timestamps();

            $table->unique(['participacion_id', 'numero_cuota']);
            $table->index(['fecha_vencimiento', 'estado']);
        });

        DB::statement(<<<'SQL'
            alter table cuota_individual
                add constraint chk_cuota_individual_numero
                    check (numero_cuota >= 1),
                add constraint chk_cuota_individual_montos
                    check (monto_capital >= 0 and monto_interes >= 0),
                add constraint chk_cuota_individual_estado
                    check (estado in ('pendiente', 'pagada', 'vencida', 'cancelada'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cuota_individual');
    }
};
