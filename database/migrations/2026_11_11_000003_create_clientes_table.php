<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('persona_id')->unique()->constrained('personas')->restrictOnDelete();
            $table->foreignId('asesor_id')->nullable()->constrained('asesores')->restrictOnDelete();
            $table->string('infocorp', 50)->nullable();
            $table->string('ciclo', 50)->nullable();
            $table->string('condicion_vivienda', 50)->nullable();
            $table->string('actividad', 100)->nullable();
            $table->string('condicion_personal', 50)->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
