<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use RuntimeException;

final class DuplicateErpOrders extends RuntimeException
{
    /** @param list<ErpSalesOrder> $orders */
    public function __construct(public readonly string $reference, public readonly array $orders)
    {
        parent::__construct(count($orders)." active ERP orders for {$reference}.");
    }
}
