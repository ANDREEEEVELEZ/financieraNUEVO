<?php

namespace App\Enums;

enum EstadoMora: string
{
    case Pendiente = 'pendiente';
    case ParcialmentePagada = 'parcialmente_pagada';
    case Pagada = 'pagada';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::ParcialmentePagada => 'Parcialmente pagada',
            self::Pagada => 'Pagada',
        };
    }
}
