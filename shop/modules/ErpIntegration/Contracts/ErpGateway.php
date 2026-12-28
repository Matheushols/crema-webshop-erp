<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

use Crema\Ordering\Contracts\OrderSummary;

/**
 * Everything the shop needs from an ERP. Replacing the ERP means writing another implementation.
 *
 * Every method may throw ErpUnavailable (the result is unknown: ask again later)
 * or ErpRefused (the ERP understood and said no: asking again will not help).
 */
interface ErpGateway
{
    /** @return list<ErpSalesOrder> every order with this customer reference, rejected ones included */
    public function findOrdersByReference(string $reference): array;

    /** @return list<ErpSalesOrder> orders with a reference in this range, both ends included */
    public function findOrdersInRange(string $firstReference, string $lastReference): array;

    /** @return string the number of the new ERP order */
    public function createSalesOrder(OrderSummary $order): string;

    /** Takes every item of an ERP order out of the flow. */
    public function rejectOrder(ErpSalesOrder $order): void;

    public function fulfilment(ErpSalesOrder $order): ErpFulfilment;

    /** @return array<string, int> unrestricted stock by material */
    public function stock(): array;
}
