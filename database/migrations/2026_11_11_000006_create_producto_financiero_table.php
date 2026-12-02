<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('producto_financiero', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 100);
            $table->string('tipo', 20)->collation('utf8mb4_bin');
            $table->decimal('tasa_interes', 6, 3);
            $table->decimal('tasa_mora', 6, 3);
            $table->string('frecuencia_pago', 20);
            $table->string('periodo_tasa_interes', 20);
            $table->string('tipo_calculo_interes', 20)->default('flat');
            $table->unsignedSmallInteger('plazo_min_cuotas');
            $table->unsignedSmallInteger('plazo_max_cuotas');
            $table->decimal('monto_min', 12, 2);
            $table->decimal('monto_max', 12, 2);
            $table->unsignedTinyInteger('integrantes_min')->nullable();
            $table->unsignedTinyInteger('integrantes_max')->nullable();
            $table->unsignedTinyInteger('max_prestamos_activos_por_cliente')->default(1);
            $table->unsignedSmallInteger('dias_recuperacion')->nullable();
            $table->date('vigencia_desde');
            $table->date('vigencia_hasta')->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index(['tipo', 'estado']);
            $table->unique(['id', 'tipo']);
        });

        DB::statement(<<<'SQL'
            alter table producto_financiero
                add constraint chk_producto_tipo
                    check (tipo in ('grupal', 'individual')),
                add constraint chk_producto_tasas
                    check (tasa_interes >= 0 and tasa_mora >= 0),
                add constraint chk_producto_plazo
                    check (plazo_min_cuotas >= 1 and plazo_max_cuotas >= plazo_min_cuotas),
                add constraint chk_producto_monto
                    check (monto_min > 0 and monto_max >= monto_min),
                add constraint chk_producto_vigencia
                    check (vigencia_hasta is null or vigencia_hasta >= vigencia_desde),
                add constraint chk_producto_periodo
                    check (periodo_tasa_interes in ('diario', 'semanal', 'quincenal', 'mensual', 'anual')),
                add constraint chk_producto_calculo
                    check (tipo_calculo_interes in ('flat')),
                add constraint chk_producto_estado
                    check (estado in ('activo', 'inactivo')),
                add constraint chk_producto_integrantes
                    check (
                        (tipo = 'individual' and integrantes_min is null and integrantes_max is null)
                        or (tipo = 'grupal' and integrantes_min is not null and integrantes_max is not null
                            and integrantes_min >= 1 and integrantes_max >= integrantes_min)
                    )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('producto_financiero');
    }
};
