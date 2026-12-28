<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use Carbon\CarbonInterface;

/** What other modules may ask about orders, and the few changes they may make. */
interface Orders
{
    public function find(string $number): ?OrderSummary;

    /** @return list<OrderSummary> ordered by number */
    public function withStatus(OrderStatus ...$statuses): array;

    /** @return list<OrderSummary> paid orders, whatever happened to them later, ordered by number */
    public function paidSince(CarbonInterface $since): array;

    /**
     * Applies a payment. Call it inside a transaction: it locks the order.
     *
     * @throws PaymentRefused when the amount differs from the total
     */
    public function applyPayment(PaymentConfirmation $payment): PaymentEffect;

    /** Records the ERP order. Repeating it changes nothing. */
    public function markSentToErp(string $number, string $erpSalesOrder): void;

    /** Follows the ERP forward, one step at a time. Never goes back. */
    public function advanceTo(string $number, OrderStatus $status): void;
}
