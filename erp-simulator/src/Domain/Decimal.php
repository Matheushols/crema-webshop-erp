<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

/** Decimal text, calculated with BCMath. Floats never appear in this service. */
final class Decimal
{
    private const int SCALE = 6;

    /** @return numeric-string */
    public static function parse(mixed $value, string $field): string
    {
        $text = is_int($value) ? (string) $value : $value;

        if (! is_string($text) || preg_match('/^-?\d{1,12}(\.\d{1,6})?$/', $text) !== 1 || ! is_numeric($text)) {
            throw DomainError::invalid("{$field} must be a decimal number sent as a string.");
        }

        return $text;
    }

    /** @return numeric-string */
    public static function positive(mixed $value, string $field): string
    {
        $number = self::parse($value, $field);

        if (self::compare($number, '0') <= 0) {
            throw DomainError::invalid("{$field} must be greater than zero.");
        }

        return self::quantity($number);
    }

    /**
     * Quantities have up to three decimals, without trailing zeros.
     *
     * @return numeric-string
     */
    public static function quantity(string $value): string
    {
        $rounded = bcround(self::numeric($value), 3);
        $text = str_contains($rounded, '.') ? rtrim(rtrim($rounded, '0'), '.') : $rounded;

        return self::numeric($text === '-0' ? '0' : $text);
    }

    /** @return numeric-string */
    public static function money(string $value): string
    {
        return bcround(self::numeric($value), 2);
    }

    /** @return numeric-string */
    public static function add(string $a, string $b): string
    {
        return bcadd(self::numeric($a), self::numeric($b), self::SCALE);
    }

    /** @return numeric-string */
    public static function subtract(string $a, string $b): string
    {
        return bcsub(self::numeric($a), self::numeric($b), self::SCALE);
    }

    /** @return numeric-string */
    public static function multiply(string $a, string $b): string
    {
        return bcmul(self::numeric($a), self::numeric($b), self::SCALE);
    }

    /** @return numeric-string */
    public static function wholeUnits(string $total, string $unit): string
    {
        return bcdiv(self::numeric($total), self::numeric($unit), 0);
    }

    public static function compare(string $a, string $b): int
    {
        return bccomp(self::numeric($a), self::numeric($b), self::SCALE);
    }

    /** @return numeric-string */
    private static function numeric(string $value): string
    {
        return is_numeric($value) ? $value : throw new \LogicException("Not a decimal: {$value}");
    }
}
