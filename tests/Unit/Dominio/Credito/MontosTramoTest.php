<?php

use App\Dominio\Credito\MontosTramo;

it('builds the amounts from the minimum to the maximum in steps', function (): void {
    $montos = MontosTramo::desdeRango('400.00', '700.00', 100);

    expect(array_map(fn ($monto): string => $monto->toDecimal(), $montos))
        ->toBe(['400.00', '500.00', '600.00', '700.00']);
});

it('does not offer an unaligned maximum', function (): void {
    $montos = MontosTramo::desdeRango('400.00', '950.00', 100);

    expect(array_map(fn ($monto): string => $monto->toDecimal(), $montos))
        ->toBe(['400.00', '500.00', '600.00', '700.00', '800.00', '900.00']);
});

it('offers a single amount when the range is closed', function (): void {
    $montos = MontosTramo::desdeRango('400.00', '400.00', 100);

    expect($montos)->toHaveCount(1)
        ->and($montos[0]->toDecimal())->toBe('400.00');
});

it('rejects a non-positive step and an inverted range', function (string $min, string $max, int $paso): void {
    expect(fn () => MontosTramo::desdeRango($min, $max, $paso))->toThrow(InvalidArgumentException::class);
})->with([
    ['400.00', '700.00', 0],
    ['400.00', '700.00', -100],
    ['700.00', '400.00', 100],
    ['0.00', '400.00', 100],
]);
