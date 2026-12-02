<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuota_individual_id')->unique()->constrained('cuota_individual')->restrictOnDelete();
            $table->unsignedInteger('dias_atraso')->default(0);
            $table->decimal('monto_mora', 12, 2)->default(0);
            $table->date('fecha_calculo');
            $table->string('estado', 20)->default('pendiente');
            $table->timestamps();

            $table->index('estado');
            $table->index('fecha_calculo');
        });

        DB::statement(<<<'SQL'
            alter table moras
                add constraint chk_moras_monto
                    check (monto_mora >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('moras');
    }
};
