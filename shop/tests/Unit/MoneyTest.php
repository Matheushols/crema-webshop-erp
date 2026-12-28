<?php

declare(strict_types=1);

use App\Support\Money;

it('calculates the worked example without floats', function (): void {
    $items = Money::of('9.50')->times(2)->plus(Money::of('24.00'));

    expect($items->amount)->toBe('43.00')
        ->and($items->plus(Money::of('4.95'))->amount)->toBe('47.95')
        ->and(Money::fromDatabase(9.5)->amount)->toBe('9.50')
        ->and(Money::fromDatabase('9.50')->equals(Money::of('9.5')))->toBeTrue();
});

it('refuses anything that is not an amount', function (string $text): void {
    expect(fn () => Money::of($text))->toThrow(InvalidArgumentException::class);
})->with(['', '-1.00', '1.001', '1e3', '1,50', ' 1']);
