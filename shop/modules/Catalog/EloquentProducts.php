<?php

declare(strict_types=1);

namespace Crema\Catalog;

use Crema\Catalog\Contracts\ProductInfo;
use Crema\Catalog\Contracts\Products;

final readonly class EloquentProducts implements Products
{
    public function all(): array
    {
        $products = [];
        foreach (Product::query()->orderBy('sku')->get() as $product) {
            $products[$product->sku] = $product->info();
        }

        return $products;
    }

    public function find(string $sku): ?ProductInfo
    {
        return Product::query()->find($sku)?->info();
    }

    public function describe(string $sku, ?string $generatedText): void
    {
        Product::query()->whereKey($sku)->update(['generated_text' => $generatedText]);
    }
}
