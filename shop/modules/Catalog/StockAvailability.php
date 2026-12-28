<?php

declare(strict_types=1);

namespace Crema\Catalog;

use Crema\Catalog\Contracts\Availability;
use Crema\Catalog\Contracts\CommittedQuantities;
use Crema\Catalog\Contracts\StockOnHand;

final readonly class StockAvailability implements Availability
{
    public function __construct(private StockOnHand $stock, private CommittedQuantities $committed) {}

    public function of(array $skus): array
    {
        // Orders first. If the ERP issues goods between the two reads, the bags are counted
        // twice as gone and never twice as available.
        $committed = $this->committed->quantities($skus);
        $stock = $this->stock->quantities($skus);
        $available = [];

        foreach ($skus as $sku) {
            $available[$sku] = max(0, ($stock[$sku] ?? 0) - ($committed[$sku] ?? 0));
        }

        return $available;
    }

    public function lockAndGet(array $skus): array
    {
        // Always in the same order, so two checkouts cannot deadlock.
        Product::query()->whereKey($skus)->orderBy('sku')->lockForUpdate()->get(['sku']);

        return $this->of($skus);
    }
}
