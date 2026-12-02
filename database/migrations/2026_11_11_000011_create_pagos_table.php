<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestamo_id')->constrained('prestamos')->restrictOnDelete();
            $table->decimal('monto', 12, 2);
            $table->string('metodo', 30);
            $table->string('codigo_operacion', 50)->nullable();
            $table->dateTime('fecha_pago');
            $table->foreignId('registrado_por_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->collation('utf8mb4_bin')->default('registrado');
            $table->timestamps();

            $table->unique('codigo_operacion');
            $table->index('fecha_pago');
            $table->index('monto');
            $table->index('estado');
        });

        DB::statement(<<<'SQL'
            alter table pagos
                add constraint chk_pagos_monto
                    check (monto > 0),
                add constraint chk_pagos_estado
                    check (estado in ('registrado', 'anulado'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
