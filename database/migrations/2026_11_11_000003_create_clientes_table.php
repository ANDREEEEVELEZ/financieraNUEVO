<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('persona_id')->unique()->constrained('personas')->restrictOnDelete();
            $table->foreignId('asesor_id')->constrained('asesores')->restrictOnDelete();
            $table->foreignId('creado_por_id')->constrained('users')->restrictOnDelete();
            $table->date('asesor_desde');
            $table->foreignId('asesor_asignado_por_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('infocorp', 50)->nullable();
            $table->unsignedTinyInteger('ciclo')->default(1);
            $table->string('elegibilidad', 20)->default('apto');
            $table->string('motivo_no_apto', 255)->nullable();
            $table->string('motivo_retiro', 255)->nullable();
            $table->date('castigo_hasta')->nullable();
            $table->foreignId('elegibilidad_por_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('elegibilidad_en')->nullable();
            $table->string('condicion_vivienda', 50)->nullable();
            $table->string('actividad', 100)->nullable();
            $table->string('condicion_personal', 50)->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index('estado');
            $table->index('elegibilidad');
            $table->index('condicion_vivienda');
            $table->index('condicion_personal');
        });

        DB::statement(<<<'SQL'
            alter table clientes
                add constraint chk_clientes_ciclo
                    check (ciclo >= 1),
                add constraint chk_clientes_elegibilidad
                    check (elegibilidad in ('apto', 'no_apto'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
