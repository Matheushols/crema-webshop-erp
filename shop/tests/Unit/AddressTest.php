<?php

declare(strict_types=1);

use Crema\Ordering\Contracts\Address;
use Crema\Ordering\Contracts\Country;

it('writes a postcode the way its country does', function (Country $country, string $typed, ?string $expected): void {
    expect($country->postcode($typed))->toBe($expected);
})->with([
    [Country::Belgium, ' B-9820 ', '9820'],
    [Country::Belgium, '0999', null],
    [Country::France, '75001', '75001'],
    [Country::France, '97400', null],
    [Country::Germany, 'DE-01067', '01067'],
    [Country::Germany, '1067', null],
    [Country::Luxembourg, 'l-1111', '1111'],
    [Country::Netherlands, '1012ab', '1012 AB'],
    [Country::Netherlands, '1012', null],
]);

it('accepts its own postcode examples', function (Country $country): void {
    expect($country->postcode($country->postcodeExample()))->toBe($country->postcodeExample());
})->with(Country::cases());

it('puts the lines in the order of the country', function (): void {
    expect((new Address('Kerkstraat', '12', '3', '9820', 'Merelbeke', Country::Belgium))->lines())
        ->toBe(['Kerkstraat 12, box 3', '9820 Merelbeke', 'Belgium'])
        ->and((new Address('Rue de Rivoli', '12 bis', null, '75001', 'Paris', Country::France))->lines())
        ->toBe(['12 bis Rue de Rivoli', '75001 Paris', 'France']);
});

it('cannot exist without a usable house number', function (): void {
    new Address('Kerkstraat', 'x', null, '9820', 'Merelbeke', Country::Belgium);
})->throws(InvalidArgumentException::class);
