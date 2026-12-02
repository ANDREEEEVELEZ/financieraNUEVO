<?php

namespace App\Dominio;

use InvalidArgumentException;

/**
 * Monetary amount in integer cents.
 *
 * The persistence boundary is a decimal string; every arithmetic operation
 * runs on integers. Repartition uses quotient and remainder so the last part
 * absorbs the difference and the sum always equals the original amount
 * (ADR 0002 §2.3).
 */
final readonly class Dinero
{
    private function __construct(private int $cents) {}

    public static function cero(): self
    {
        return new self(0);
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    /**
     * Accept a decimal string such as "1234.50", "-12.5" or "100".
     *
     * More than two decimals is rejected instead of silently rounded: the
     * database column is DECIMAL(12,2) and money never carries fractions of a
     * cent.
     */
    public static function fromDecimal(string $amount): self
    {
        if (! preg_match('/^(-?)(\d{1,10})(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw new InvalidArgumentException("Invalid monetary amount: {$amount}");
        }

        $units = (int) $matches[2];
        $fraction = str_pad($matches[3] ?? '', 2, '0');
        $cents = $units * 100 + (int) $fraction;

        return new self($matches[1] === '-' ? -$cents : $cents);
    }

    public function cents(): int
    {
        return $this->cents;
    }

    public function toDecimal(): string
    {
        $sign = $this->cents < 0 ? '-' : '';
        $absolute = abs($this->cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    public function add(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function subtract(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function multiply(int $factor): self
    {
        return new self($this->cents * $factor);
    }

    public function negate(): self
    {
        return new self(-$this->cents);
    }

    public function absolute(): self
    {
        return new self(abs($this->cents));
    }

    /**
     * Split the amount into the requested number of parts.
     *
     * The first parts receive the quotient and the last one absorbs the
     * remainder, so the parts add up to the original amount.
     *
     * @return list<self>
     */
    public function allocate(int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('The number of parts must be at least one.');
        }

        $quotient = intdiv($this->cents, $parts);
        $result = array_fill(0, $parts - 1, new self($quotient));
        $result[] = new self($this->cents - $quotient * ($parts - 1));

        return $result;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function compareTo(self $other): int
    {
        return $this->cents <=> $other->cents;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function __toString(): string
    {
        return $this->toDecimal();
    }
}
