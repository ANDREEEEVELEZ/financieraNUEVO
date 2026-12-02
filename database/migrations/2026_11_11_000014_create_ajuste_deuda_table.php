<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajuste_deuda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestamo_id')->constrained('prestamos')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->decimal('monto', 12, 2);
            $table->text('motivo');
            $table->foreignId('creado_por_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('aplicado');
            $table->timestamps();

            $table->index('estado');
        });

        DB::statement(<<<'SQL'
            alter table ajuste_deuda
                add constraint chk_ajuste_deuda_monto
                    check (monto > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ajuste_deuda');
    }
};
