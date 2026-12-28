<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use App\Support\Money;

final readonly class OrderLineSummary
{
    public function __construct(
        public string $sku,
        public string $name,
        public int $quantity,
        public Money $unitPrice,
    ) {}
}
