<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpRefused;
use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use Crema\Ordering\Contracts\OrderSummary;

final readonly class SendOrderToErp
{
    public function __construct(private ErpGateway $erp) {}

    /** @return string the ERP order number */
    public function handle(OrderSummary $order): string
    {
        // A previous attempt may have succeeded without us receiving the answer.
        $existing = $this->erp->findOrdersByReference($order->number);
        $active = array_values(array_filter($existing, static fn (ErpSalesOrder $found): bool => $found->isActive()));

        return match (true) {
            $existing === [] => $this->erp->createSalesOrder($order),
            count($active) === 1 => $active[0]->number,
            count($active) > 1 => throw new DuplicateErpOrders($order->number, $active),
            // Somebody cancelled it there on purpose. Creating it again is not our decision.
            default => throw new ErpRefused('SHOP/001', "ERP order {$existing[0]->number} exists and all its items are rejected."),
        };
    }
}
