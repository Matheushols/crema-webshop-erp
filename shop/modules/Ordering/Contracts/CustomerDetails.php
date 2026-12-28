<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

final readonly class CustomerDetails
{
    public function __construct(
        public string $customerId,
        public string $name,
        public string $email,
        public Address $address,
    ) {}
}
