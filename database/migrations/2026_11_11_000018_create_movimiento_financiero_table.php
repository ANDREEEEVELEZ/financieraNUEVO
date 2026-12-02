<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimiento_financiero', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20)->collation('utf8mb4_bin');
            $table->string('concepto', 255);
            $table->decimal('monto', 12, 2);
            $table->dateTime('fecha');
            $table->string('referencia_tipo', 50)->nullable();
            $table->unsignedBigInteger('referencia_id')->nullable();
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->restrictOnDelete();
            $table->foreignId('creado_por_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('registrado');
            $table->timestamps();

            $table->index(['tipo', 'fecha']);
            $table->index(['referencia_tipo', 'referencia_id']);
            $table->index('estado');
            $table->index('concepto');
            $table->index('monto');
        });

        DB::statement(<<<'SQL'
            alter table movimiento_financiero
                add constraint chk_movimiento_tipo
                    check (tipo in ('ingreso', 'egreso')),
                add constraint chk_movimiento_monto
                    check (monto > 0),
                add constraint chk_movimiento_referencia
                    check ((referencia_tipo is null) = (referencia_id is null))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('movimiento_financiero');
    }
};
