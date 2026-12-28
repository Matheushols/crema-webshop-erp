<?php

declare(strict_types=1);

namespace Crema\Catalog\Contracts;

interface Products
{
    /** @return array<string, ProductInfo> by SKU */
    public function all(): array;

    public function find(string $sku): ?ProductInfo;

    /** Replaces the text shown in the shop. The stored text stays as the fallback. */
    public function describe(string $sku, ?string $generatedText): void;
}
