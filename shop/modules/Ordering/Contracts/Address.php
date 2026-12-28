<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use InvalidArgumentException;

/** An address a carrier can use. One that is incomplete cannot be created. */
final readonly class Address
{
    /** 12, 12A, 12 bis, 12-14 */
    public const string HOUSE_NUMBER = '/^[1-9]\d{0,4}([ \-\/]?[\p{L}\d]{1,4})?$/Du';

    /** At least two letters somewhere: a street or a city is never only a number. */
    public const string NAME = '/\p{L}.*\p{L}/u';

    public string $postcode;

    public function __construct(
        public string $street,
        public string $houseNumber,
        public ?string $box,
        string $postcode,
        public string $city,
        public Country $country,
    ) {
        $this->postcode = $country->postcode($postcode)
            ?? throw new InvalidArgumentException("{$postcode} is not a postcode of {$country->label()}.");

        if (preg_match(self::HOUSE_NUMBER, $houseNumber) !== 1) {
            throw new InvalidArgumentException('The house number is missing or malformed.');
        }
        if (preg_match(self::NAME, $street) !== 1 || preg_match(self::NAME, $city) !== 1) {
            throw new InvalidArgumentException('The street and the city need a name.');
        }
    }

    /** @return list<string> as printed on the parcel, below the name */
    public function lines(): array
    {
        $street = $this->country->putsNumberFirst()
            ? "{$this->houseNumber} {$this->street}"
            : "{$this->street} {$this->houseNumber}";

        return [
            $this->box === null ? $street : "{$street}, box {$this->box}",
            "{$this->postcode} {$this->city}",
            $this->country->label(),
        ];
    }
}
