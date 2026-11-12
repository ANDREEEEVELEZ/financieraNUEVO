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
            $table->foreignId('asesor_id')->nullable()->constrained('asesores')->restrictOnDelete();
            $table->string('nombre', 100);
            $table->date('fecha_registro');
            $table->string('calificacion', 50)->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grupos');
    }
};
