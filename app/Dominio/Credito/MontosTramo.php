<?php

namespace App\Dominio\Credito;

use App\Dominio\Dinero;
use InvalidArgumentException;

/**
 * Amounts offered by a credit tramo, from its minimum to its maximum in
 * fixed steps. Arithmetic runs on integer cents; decimal strings are only
 * the boundary used by the forms (ADR 0002, ADR 0004 §decisión).
 */
final readonly class MontosTramo
{
    /**
     * @return list<Dinero>
     */
    public static function desdeRango(string $minimo, string $maximo, int $paso): array
    {
        if ($paso < 1) {
            throw new InvalidArgumentException('El paso del tramo debe ser positivo.');
        }

        $actual = Dinero::fromDecimal($minimo);
        $tope = Dinero::fromDecimal($maximo);
        $incremento = Dinero::fromCents($paso * 100);

        if (! $actual->isPositive() || $tope->compareTo($actual) < 0) {
            throw new InvalidArgumentException('El rango del tramo es inválido.');
        }

        $montos = [];

        while ($actual->compareTo($tope) <= 0) {
            $montos[] = $actual;
            $actual = $actual->add($incremento);
        }

        return $montos;
    }
}
