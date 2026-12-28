<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

/** Where the shop delivers. Each country writes its postcodes in its own way. */
enum Country: string
{
    case Belgium = 'BE';
    case France = 'FR';
    case Germany = 'DE';
    case Luxembourg = 'LU';
    case Netherlands = 'NL';

    public function label(): string
    {
        return $this->name;
    }

    public function postcodeExample(): string
    {
        return match ($this) {
            self::Belgium => '1000',
            self::France => '75001',
            self::Germany => '10115',
            self::Luxembourg => '1111',
            self::Netherlands => '1012 AB',
        };
    }

    /** Written the way the post expects it, or null when it cannot be a postcode of this country. */
    public function postcode(string $text): ?string
    {
        $text = (string) preg_replace("/^{$this->value[0]}{$this->value[1]}?-|\s+/", '', strtoupper(trim($text)));
        $valid = preg_match(match ($this) {
            self::Belgium => '/^[1-9]\d{3}$/D',
            // 97 and 98 are overseas. The parcel rate of the shop does not cover them.
            self::France => '/^(?!00|9[6-9])\d{5}$/D',
            self::Germany => '/^(?!00)\d{5}$/D',
            self::Luxembourg => '/^[1-9]\d{3}$/D',
            self::Netherlands => '/^[1-9]\d{3}[A-Z]{2}$/D',
        }, $text) === 1;

        return match (true) {
            ! $valid => null,
            $this === self::Netherlands => substr($text, 0, 4).' '.substr($text, 4),
            default => $text,
        };
    }

    public function putsNumberFirst(): bool
    {
        return $this === self::France || $this === self::Luxembourg;
    }
}
