<?php

namespace App\Enums;

enum Elegibilidad: string
{
    case Apto = 'apto';
    case NoApto = 'no_apto';

    public function label(): string
    {
        return match ($this) {
            self::Apto => 'Apto',
            self::NoApto => 'No apto',
        };
    }

    public function isApto(): bool
    {
        return $this === self::Apto;
    }
}
