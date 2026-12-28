<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

/** The visitor behind the current request. Orders are always looked up by owner. */
interface CurrentCustomer
{
    public function id(): string;

    public function order(string $number): ?OrderSummary;

    /** @return list<string> name and address, line by line. Empty when the order is not theirs. */
    public function parcelLabel(string $number): array;
}
