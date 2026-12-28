<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\Clock;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\NumberRanges;
use Crema\Erp\Persistence\SalesOrders;

/** Items are delivered in full. Batches are picked later, when the goods issue is posted. */
final readonly class CreateDelivery
{
    public function __construct(
        private Database $db,
        private NumberRanges $numbers,
        private SalesOrders $orders,
        private Clock $clock,
    ) {}

    /** @param list<string>|null $onlyItems null delivers everything that is open */
    public function handle(string $order, ?array $onlyItems = null): string
    {
        return $this->db->transaction(function () use ($order, $onlyItems): string {
            $this->orders->get($order);

            $open = array_values(array_filter(
                $this->orders->items($order),
                static fn (array $item): bool => $item['rejection_reason'] === ''
                    && $item['delivered'] === '0'
                    && ($onlyItems === null || in_array($item['sales_order_item'], $onlyItems, true)),
            ));

            if ($open === [] || ($onlyItems !== null && count($open) !== count(array_unique($onlyItems)))) {
                throw DomainError::documentStatus("Sales order {$order} has no open items for this delivery.");
            }

            $delivery = $this->numbers->next('delivery');
            $this->db->insert('delivery', [
                'delivery_document' => $delivery, 'sales_order' => $order,
                'goods_movement_status' => 'A', 'creation_date' => $this->clock->today(),
            ]);

            foreach ($open as $index => $item) {
                $this->db->insert('delivery_item', [
                    'delivery_document' => $delivery,
                    'delivery_item' => (string) (($index + 1) * 10),
                    'sales_order' => $order,
                    'sales_order_item' => $item['sales_order_item'],
                    'material' => $item['material'],
                    'quantity' => $item['requested_quantity'],
                    'unit' => $item['requested_quantity_unit'],
                ]);
            }

            $this->orders->refresh($order);

            return $delivery;
        });
    }
}
