<?php

use App\Filament\Dashboard\Pages\AsistenteVirtual;
use App\Http\Controllers\AsistenteController;
use App\Models\ConsultaAsistente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, RefreshDatabase::class);

describe('Retiro del asistente virtual', function (): void {

    it('no registra la tabla de consultas del asistente', function (): void {
        expect(Schema::hasTable('consultas_asistente'))->toBeFalse();
    });

    it('retira el modelo y el controlador que persistian o exponia el esquema', function (): void {
        expect(class_exists(ConsultaAsistente::class))->toBeFalse();
        expect(class_exists(AsistenteController::class))->toBeFalse();
    });

    it('deshabilita la pagina del asistente y su navegacion', function (): void {
        expect(AsistenteVirtual::canAccess())->toBeFalse();
        expect(AsistenteVirtual::shouldRegisterNavigation())->toBeFalse();
    });

});
