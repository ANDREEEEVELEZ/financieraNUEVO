<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asesor_id')->constrained('asesores')->restrictOnDelete();
            $table->foreignId('creado_por_id')->constrained('users')->restrictOnDelete();
            $table->date('asesor_desde');
            $table->foreignId('asesor_asignado_por_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->date('fecha_registro');
            $table->string('calificacion', 50)->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index('estado');
            $table->index('nombre');
            $table->index('fecha_registro');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grupos');
    }
};
