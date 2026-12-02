<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prestamos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_financiero_id');
            $table->foreignId('grupo_id')->nullable()->constrained('grupos')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('asesor_id')->constrained('asesores')->restrictOnDelete();
            $table->foreignId('asesor_origen_id')->constrained('asesores')->restrictOnDelete();
            $table->string('tipo', 20)->collation('utf8mb4_bin');
            $table->decimal('monto_solicitado', 12, 2);
            $table->decimal('monto_aprobado', 12, 2)->nullable();
            $table->decimal('monto_final', 12, 2)->nullable();
            $table->decimal('tasa_interes', 6, 3);
            $table->decimal('tasa_mora', 6, 3);
            $table->string('frecuencia_pago', 20);
            $table->string('periodo_tasa_interes', 20);
            $table->string('tipo_calculo_interes', 20)->default('flat');
            $table->unsignedSmallInteger('numero_cuotas');
            $table->date('fecha_solicitud');
            $table->date('fecha_aprobacion')->nullable();
            $table->date('fecha_firma')->nullable();
            $table->date('fecha_desembolso')->nullable();
            $table->string('origen', 30)->nullable();
            $table->foreignId('prestamo_origen_id')->nullable()->constrained('prestamos')->restrictOnDelete();
            $table->string('estado', 20)->collation('utf8mb4_bin')->default('pendiente');
            $table->timestamps();

            $table->foreign(['producto_financiero_id', 'tipo'])
                ->references(['id', 'tipo'])->on('producto_financiero')->restrictOnDelete();
            $table->index('estado');
            $table->index(['tipo', 'estado']);
            $table->index('fecha_solicitud');
            $table->index('monto_solicitado');
            $table->index('monto_aprobado');
            $table->index('monto_final');
        });

        DB::statement(<<<'SQL'
            alter table prestamos
                add constraint chk_prestamos_tipo
                    check (tipo in ('grupal', 'individual')),
                add constraint chk_prestamos_dueno
                    check (
                        (tipo = 'grupal' and grupo_id is not null and cliente_id is null)
                        or (tipo = 'individual' and grupo_id is null and cliente_id is not null)
                    ),
                add constraint chk_prestamos_estado
                    check (estado in (
                        'pendiente', 'observado', 'aprobado', 'firmado',
                        'activo', 'finalizado', 'rechazado', 'cancelado'
                    )),
                add constraint chk_prestamos_montos
                    check (
                        monto_solicitado > 0
                        and (monto_aprobado is null
                            or (monto_aprobado > 0 and monto_aprobado <= monto_solicitado))
                        and (monto_final is null
                            or (monto_final > 0 and monto_aprobado is not null and monto_final <= monto_aprobado))
                    ),
                add constraint chk_prestamos_cuotas
                    check (numero_cuotas >= 1),
                add constraint chk_prestamos_tasas
                    check (tasa_interes >= 0 and tasa_mora >= 0),
                add constraint chk_prestamos_periodo
                    check (periodo_tasa_interes in ('diario', 'semanal', 'quincenal', 'mensual', 'anual')),
                add constraint chk_prestamos_calculo
                    check (tipo_calculo_interes in ('flat'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prestamos');
    }
};
