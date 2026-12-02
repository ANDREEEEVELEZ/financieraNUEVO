<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('separaciones_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('prestamo_origen_id')->nullable()->constrained('prestamos')->restrictOnDelete();
            $table->foreignId('grupo_origen_id')->nullable()->constrained('grupos')->restrictOnDelete();
            $table->decimal('deuda_congelada', 12, 2);
            $table->decimal('penalizacion', 12, 2)->default(0);
            $table->date('fecha_separacion');
            $table->string('motivo', 255);
            $table->foreignId('ejecutado_por_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('registrada');
            $table->timestamps();

            $table->index('estado');
            $table->index('fecha_separacion');
        });

        DB::statement(<<<'SQL'
            alter table separaciones_clientes
                add constraint chk_separaciones_montos
                    check (deuda_congelada >= 0 and penalizacion >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('separaciones_clientes');
    }
};
