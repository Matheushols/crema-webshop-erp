<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\DomainError;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\SalesOrders;

/** ER06: the item stays in the order but leaves the flow. */
final readonly class RejectItem
{
    public function __construct(private Database $db, private SalesOrders $orders) {}

    public function handle(string $order, string $item, string $reason): void
    {
        if (preg_match('/^[A-Z0-9]{1,2}$/', $reason) !== 1) {
            throw DomainError::invalid('SalesDocumentRjcnReason must have 1 or 2 capital letters or digits.');
        }

        $this->db->transaction(function () use ($order, $item, $reason): void {
            $found = array_find(
                $this->orders->items($order),
                static fn (array $row): bool => $row['sales_order_item'] === $item,
            ) ?? throw DomainError::notFound("Item {$item} of sales order {$order} does not exist.");

            if ($found['delivered'] === '1') {
                throw DomainError::documentStatus("Item {$item} of sales order {$order} already has a delivery.");
            }

            $this->db->run(
                'UPDATE sales_order_item SET rejection_reason = ? WHERE sales_order = ? AND sales_order_item = ?',
                [$reason, $order, $item],
            );
            $this->orders->refresh($order);
        });
    }
}
