<?php

use App\Http\Controllers\ContratoGrupoController;
use App\Http\Controllers\MoraPdfController;
use App\Http\Controllers\PagoPdfController;
use Illuminate\Support\Facades\Route;

Route::redirect('/login', '/dashboard/login')->name('login');

Route::get('/', function () {
    return redirect()->route('filament.dashboard.auth.login');
});

Route::middleware([
    'auth',
    \App\Http\Middleware\CheckUserActive::class,
    'role:super_admin|Jefe de operaciones|Jefe de creditos|Asesor',
])->group(function () {
    Route::get('/contratos/prestamos/{prestamo}', [ContratoGrupoController::class, 'imprimirContratos'])
        ->name('contratos.prestamos.imprimir');

    Route::get('/pagos/exportar/pdf', [PagoPdfController::class, 'exportar'])
        ->name('pagos.exportar.pdf');

    Route::get('/moras/exportar-pdf', [MoraPdfController::class, 'exportar'])
        ->name('moras.exportar.pdf');
});
