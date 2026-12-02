<?php

use App\Dominio\Dinero;

it('builds from a decimal string without losing cents', function (string $amount, int $expected): void {
    expect(Dinero::fromDecimal($amount)->cents())->toBe($expected);
})->with([
    ['100.00', 10000],
    ['100.5', 10050],
    ['100', 10000],
    ['0.01', 1],
    ['-5.25', -525],
    ['-0.50', -50],
    ['00.50', 50],
]);

it('rejects amounts that are not plain decimals with up to two places', function (string $amount): void {
    expect(fn () => Dinero::fromDecimal($amount))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'thousands separator' => ['1,000.00'],
    'three decimals' => ['1.234'],
    'scientific notation' => ['1e3'],
    'currency symbol' => ['S/ 10.00'],
    'trailing dot' => ['10.'],
    'leading space' => [' 10.00'],
]);

it('round-trips between cents and the decimal string boundary', function (int $cents, string $decimal): void {
    expect(Dinero::fromCents($cents)->toDecimal())->toBe($decimal)
        ->and(Dinero::fromDecimal($decimal)->cents())->toBe($cents);
})->with([
    [10000, '100.00'],
    [1, '0.01'],
    [0, '0.00'],
    [-525, '-5.25'],
    [99, '0.99'],
    [-50, '-0.50'],
]);

it('adds, subtracts and multiplies on integers', function (): void {
    $capital = Dinero::fromDecimal('1000.00');
    $interest = Dinero::fromDecimal('120.50');

    expect($capital->add($interest)->toDecimal())->toBe('1120.50')
        ->and($capital->subtract($interest)->toDecimal())->toBe('879.50')
        ->and($capital->multiply(3)->toDecimal())->toBe('3000.00');
});

it('allocates quotient and remainder with the last part absorbing the difference', function (): void {
    $parts = Dinero::fromDecimal('100.00')->allocate(3);

    expect($parts)->toHaveCount(3)
        ->and(array_map(fn (Dinero $part): string => $part->toDecimal(), $parts))
        ->toBe(['33.33', '33.33', '33.34'])
        ->and($parts[0]->add($parts[1])->add($parts[2])->toDecimal())->toBe('100.00');
});

it('allocates negative amounts without losing the sign', function (): void {
    $parts = Dinero::fromDecimal('-100.00')->allocate(3);

    expect(array_map(fn (Dinero $part): string => $part->toDecimal(), $parts))
        ->toBe(['-33.33', '-33.33', '-33.34']);
});

it('rejects a repartition with no parts', function (): void {
    expect(fn () => Dinero::fromDecimal('10.00')->allocate(0))
        ->toThrow(InvalidArgumentException::class);
});

it('compares, signs and absolute values', function (): void {
    $zero = Dinero::cero();
    $positive = Dinero::fromDecimal('10.00');
    $negative = Dinero::fromDecimal('-10.00');

    expect($zero->isZero())->toBeTrue()
        ->and($positive->isPositive())->toBeTrue()
        ->and($negative->isNegative())->toBeTrue()
        ->and($positive->compareTo($negative))->toBe(1)
        ->and($positive->equals(Dinero::fromCents(1000)))->toBeTrue()
        ->and($negative->negate()->toDecimal())->toBe('10.00')
        ->and($negative->absolute()->toDecimal())->toBe('10.00')
        ->and((string) $positive)->toBe('10.00');
});
