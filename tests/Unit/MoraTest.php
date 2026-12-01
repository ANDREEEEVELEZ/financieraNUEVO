<?php

use App\Enums\EstadoMora;
use App\Models\CuotaIndividual;
use App\Models\Mora;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

describe('Mora', function () {
    it('se asocia a una cuota individual atómica', function () {
        $cuota = CuotaIndividual::factory()->create();
        $mora = Mora::factory()->create([
            'cuota_individual_id' => $cuota->id,
        ]);

        expect($mora->cuotaIndividual)->toBeInstanceOf(CuotaIndividual::class)
            ->and($mora->cuotaIndividual->is($cuota))->toBeTrue();
    });

    it('persiste el snapshot exacto de monto, días y fecha de cálculo', function () {
        $cuota = CuotaIndividual::factory()->create();
        $mora = Mora::factory()->create([
            'cuota_individual_id' => $cuota->id,
            'monto_mora' => '12.34',
            'dias_atraso' => 5,
            'fecha_calculo' => '2026-01-15',
            'estado' => EstadoMora::Pendiente,
        ]);

        $persistida = DB::table('moras')->where('id', $mora->id)->first();

        expect((string) $persistida->monto_mora)->toBe('12.34')
            ->and((int) $persistida->dias_atraso)->toBe(5)
            ->and($persistida->fecha_calculo)->toBe('2026-01-15')
            ->and($persistida->estado)->toBe('pendiente')
            ->and(method_exists($mora, 'calcularMontoMora'))->toBeFalse();
    });

    it('mantiene congelado el snapshot cuando la mora está pagada', function () {
        $cuota = CuotaIndividual::factory()->create();
        $mora = Mora::factory()->create([
            'cuota_individual_id' => $cuota->id,
            'monto_mora' => '40.00',
            'dias_atraso' => 10,
            'fecha_calculo' => '2026-02-01',
            'estado' => EstadoMora::Pagada,
        ]);

        $monto = $mora->monto_mora;
        $dias = $mora->dias_atraso;
        $fecha = $mora->fecha_calculo->toDateString();

        $fresca = $mora->fresh();

        expect($monto)->toBe('40.00')
            ->and($dias)->toBe(10)
            ->and($fecha)->toBe('2026-02-01')
            ->and($fresca->estado)->toBe(EstadoMora::Pagada)
            ->and($fresca->monto_mora)->toBe('40.00')
            ->and($fresca->dias_atraso)->toBe(10)
            ->and($fresca->fecha_calculo->toDateString())->toBe('2026-02-01');
    });

    it('no modifica fecha ni días al leer la mora', function () {
        $cuota = CuotaIndividual::factory()->create();
        $mora = Mora::factory()->create([
            'cuota_individual_id' => $cuota->id,
            'monto_mora' => '7.50',
            'dias_atraso' => 3,
            'fecha_calculo' => '2026-03-10',
            'estado' => EstadoMora::ParcialmentePagada,
        ]);

        $antes = DB::table('moras')->where('id', $mora->id)->first();

        $mora->monto_mora;
        $mora->dias_atraso;
        $mora->fecha_calculo;
        $mora->estado;
        $mora->fresh();

        $despues = DB::table('moras')->where('id', $mora->id)->first();

        expect($despues->fecha_calculo)->toBe($antes->fecha_calculo)
            ->and((int) $despues->dias_atraso)->toBe((int) $antes->dias_atraso)
            ->and((string) $despues->monto_mora)->toBe((string) $antes->monto_mora)
            ->and($despues->updated_at)->toEqual($antes->updated_at);
    });
});
