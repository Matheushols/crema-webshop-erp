<?php

declare(strict_types=1);

namespace Crema\Catalog\Contracts;

/** The last known ERP stock. Implemented by whoever talks to the ERP, so the catalogue does not have to. */
interface StockOnHand
{
    /**
     * @param  list<string>  $skus
     * @return array<string, int> missing means zero
     */
    public function quantities(array $skus): array;
}
