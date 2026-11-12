<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detalles_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pago_id')->constrained('pagos')->restrictOnDelete();
            $table->foreignId('cuota_individual_id')->constrained('cuota_individual')->restrictOnDelete();
            $table->decimal('monto_capital', 12, 2)->default(0);
            $table->decimal('monto_interes', 12, 2)->default(0);
            $table->decimal('monto_mora', 12, 2)->default(0);
            $table->string('estado', 20)->collation('utf8mb4_bin')->default('activo');
            $table->timestamps();

            $table->unique(['pago_id', 'cuota_individual_id']);
            $table->index('estado');
        });

        DB::statement(<<<'SQL'
            alter table detalles_pago
                add constraint chk_detalles_pago_montos
                    check (monto_capital >= 0 and monto_interes >= 0 and monto_mora >= 0),
                add constraint chk_detalles_pago_estado
                    check (estado in ('activo', 'anulado'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('detalles_pago');
    }
};
