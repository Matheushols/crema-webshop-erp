<?php

declare(strict_types=1);

namespace Crema\Catalog\Contracts;

/** What shop orders have promised and the ERP has not yet issued. Implemented by whoever owns the orders. */
interface CommittedQuantities
{
    /**
     * @param  list<string>  $skus
     * @return array<string, int> missing means zero
     */
    public function quantities(array $skus): array;
}
