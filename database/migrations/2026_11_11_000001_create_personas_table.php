<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personas', function (Blueprint $table) {
            $table->id();
            $table->string('dni', 8)->unique();
            $table->string('nombre', 100);
            $table->string('apellidos', 150);
            $table->string('sexo', 20);
            $table->date('fecha_nacimiento')->nullable();
            $table->string('celular', 15)->nullable();
            $table->string('correo', 150)->nullable()->unique();
            $table->string('direccion', 255)->nullable();
            $table->string('distrito', 100)->nullable();
            $table->string('estado_civil', 20)->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index('estado');
            $table->index('nombre');
            $table->index('apellidos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personas');
    }
};
