<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestamo_id')->constrained('prestamos')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->decimal('monto_participacion', 12, 2);
            $table->string('estado', 20)->default('activa');
            $table->timestamps();

            $table->unique(['prestamo_id', 'cliente_id']);
            $table->index('estado');
        });

        DB::statement(<<<'SQL'
            alter table participaciones
                add constraint chk_participaciones_monto
                    check (monto_participacion > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('participaciones');
    }
};
