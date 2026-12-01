<?php

namespace App\Enums;

enum EstadoPrestamo: string
{
    case Pendiente = 'pendiente';
    case Observado = 'observado';
    case Aprobado = 'aprobado';
    case Firmado = 'firmado';
    case Activo = 'activo';
    case Finalizado = 'finalizado';
    case Rechazado = 'rechazado';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Observado => 'Observado',
            self::Aprobado => 'Aprobado',
            self::Firmado => 'Firmado',
            self::Activo => 'Activo',
            self::Finalizado => 'Finalizado',
            self::Rechazado => 'Rechazado',
            self::Cancelado => 'Cancelado',
        };
    }

    public function esTerminal(): bool
    {
        return in_array($this, [self::Finalizado, self::Rechazado, self::Cancelado], true);
    }
}
