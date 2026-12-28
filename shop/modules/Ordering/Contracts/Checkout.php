<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

interface Checkout
{
    /**
     * Reserves the items for 15 minutes at today's prices (BR03, BR04).
     *
     * @param  array<string, int>  $quantities  by SKU
     *
     * @throws OutOfStock
     */
    public function place(array $quantities, CustomerDetails $customer): OrderSummary;
}
