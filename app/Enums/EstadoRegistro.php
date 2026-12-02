<?php

namespace App\Enums;

enum EstadoRegistro: string
{
    case Activo = 'activo';
    case Inactivo = 'inactivo';

    public function label(): string
    {
        return match ($this) {
            self::Activo => 'Activo',
            self::Inactivo => 'Inactivo',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Activo;
    }
}
