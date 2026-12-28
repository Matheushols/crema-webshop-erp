<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use DomainException;

final class OutOfStock extends DomainException
{
    public function __construct(public readonly string $sku, public readonly string $name, public readonly int $available)
    {
        parent::__construct($available === 0 ? "{$name} is sold out." : "Only {$available} of {$name} left.");
    }
}
