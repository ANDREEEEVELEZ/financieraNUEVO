<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tramos de crédito por ciclo
    |--------------------------------------------------------------------------
    |
    | Semilla del catálogo `tramos_credito` (ADR 0004). En ejecución manda la
    | tabla; este archivo es la fuente del seeder y de los parámetros globales.
    |
    | Los importes son strings decimales a propósito: el dinero no se representa
    | como float (regla 3 de AGENTS.md).
    |
    | El mínimo del ciclo 5 vuelve a ser el del ciclo 1: al llegar al último
    | tramo el cliente elige cualquier monto del rango completo, no sólo el techo.
    |
    | `plazo_min_cuotas` y `plazo_max_cuotas` no se definen por tramo: el plazo
    | sale del producto. El tramo puede sobrescribirlo cuando el negocio lo pida.
    |
    */

    'tramos' => [
        1 => ['monto_min' => '400.00', 'monto_max' => '400.00'],
        2 => ['monto_min' => '400.00', 'monto_max' => '500.00'],
        3 => ['monto_min' => '400.00', 'monto_max' => '700.00'],
        4 => ['monto_min' => '400.00', 'monto_max' => '900.00'],
        5 => ['monto_min' => '400.00', 'monto_max' => '1000.00'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Granularidad del monto solicitado
    |--------------------------------------------------------------------------
    |
    | El combo de la solicitud ofrece `monto_min`, `monto_min + paso`, ... hasta
    | `monto_max`. Con 100: ciclo 3 = 400, 500, 600, 700; ciclo 5 = 400, 500,
    | ..., 1000.
    |
    */

    'paso_monto' => 100,

    /*
    |--------------------------------------------------------------------------
    | Castigo por incumplimiento
    |--------------------------------------------------------------------------
    |
    | Meses que deben pasar, desde el pago del acuerdo, para que un cliente
    | `no_apto` vuelva a `apto` con ciclo 1 (ADR 0004 §2.5).
    |
    */

    'meses_castigo' => 3,

];
