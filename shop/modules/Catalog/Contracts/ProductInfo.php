<?php

declare(strict_types=1);

namespace Crema\Catalog\Contracts;

use App\Support\Money;

final readonly class ProductInfo
{
    public function __construct(
        public string $sku,
        public string $name,
        public Money $price,
        public string $facts,
        public string $description,
    ) {}
}
