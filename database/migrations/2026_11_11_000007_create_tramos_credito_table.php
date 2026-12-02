<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramos_credito', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('ciclo')->unique();
            $table->decimal('monto_min', 12, 2);
            $table->decimal('monto_max', 12, 2);
            $table->unsignedSmallInteger('plazo_min_cuotas')->nullable();
            $table->unsignedSmallInteger('plazo_max_cuotas')->nullable();
            $table->unsignedSmallInteger('max_atraso_cuota_dias')->default(0);
            $table->unsignedSmallInteger('max_atraso_total_dias')->default(0);
            $table->boolean('requiere_pago_integro')->default(false);
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index('estado');
        });

        DB::statement(<<<'SQL'
            alter table tramos_credito
                add constraint chk_tramo_ciclo
                    check (ciclo >= 1),
                add constraint chk_tramo_montos
                    check (monto_min > 0 and monto_max >= monto_min),
                add constraint chk_tramo_plazo
                    check (
                        (plazo_min_cuotas is null and plazo_max_cuotas is null)
                        or (plazo_min_cuotas >= 1 and plazo_max_cuotas >= plazo_min_cuotas)
                    ),
                add constraint chk_tramo_estado
                    check (estado in ('activo', 'inactivo'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tramos_credito');
    }
};
