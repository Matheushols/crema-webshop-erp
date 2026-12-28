<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/** Euros with two decimals, calculated with BCMath. Never a float in a calculation. */
final readonly class Money
{
    /** @param numeric-string $amount */
    private function __construct(public string $amount) {}

    public static function of(string $amount): self
    {
        if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $amount) !== 1 || ! is_numeric($amount)) {
            throw new InvalidArgumentException("Not an amount in euros: {$amount}");
        }

        return new self(bcadd($amount, '0', 2));
    }

    /** SQLite returns numeric columns as numbers, PostgreSQL as text. */
    public static function fromDatabase(string|int|float $value): self
    {
        return self::of(is_string($value) ? $value : number_format($value, 2, '.', ''));
    }

    public static function zero(): self
    {
        return new self('0.00');
    }

    public function plus(self $other): self
    {
        return new self(bcadd($this->amount, $other->amount, 2));
    }

    public function times(int $quantity): self
    {
        return new self(bcmul($this->amount, (string) $quantity, 2));
    }

    public function equals(self $other): bool
    {
        return bccomp($this->amount, $other->amount, 2) === 0;
    }

    public function format(): string
    {
        return '€'.number_format((float) $this->amount, 2);
    }
}
