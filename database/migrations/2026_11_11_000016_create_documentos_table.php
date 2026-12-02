<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestamo_id')->nullable()->constrained('prestamos')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->string('ruta', 255);
            $table->string('mime', 100);
            $table->foreignId('subido_por_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('vigente');
            $table->timestamps();

            $table->index('estado');
        });

        DB::statement(<<<'SQL'
            alter table documentos
                add constraint chk_documentos_dueno
                    check (prestamo_id is not null or cliente_id is not null)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos');
    }
};
