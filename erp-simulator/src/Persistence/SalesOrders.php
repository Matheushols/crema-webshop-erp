<?php

declare(strict_types=1);

namespace Crema\Erp\Persistence;

use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\ProcessStatus;

final readonly class SalesOrders
{
    public function __construct(private Database $db) {}

    /** @return array<string, string|null> */
    public function get(string $order): array
    {
        return $this->db->first('SELECT * FROM sales_order WHERE sales_order = ?', [$order])
            ?? throw DomainError::notFound("Sales order {$order} does not exist.");
    }

    /** @return list<array<string, string|null>> items, with what already happened to them */
    public function items(string $order): array
    {
        return $this->db->all(<<<'SQL'
            SELECT i.*,
                   EXISTS (SELECT 1 FROM delivery_item d
                           WHERE d.sales_order = i.sales_order AND d.sales_order_item = i.sales_order_item) AS delivered,
                   EXISTS (SELECT 1 FROM delivery_item d JOIN delivery h USING (delivery_document)
                           WHERE d.sales_order = i.sales_order AND d.sales_order_item = i.sales_order_item
                             AND h.goods_movement_status = 'C') AS issued
            FROM sales_order_item i WHERE i.sales_order = ? ORDER BY CAST(i.sales_order_item AS INTEGER)
            SQL, [$order]);
    }

    /** ER07, and the total without rejected items. */
    public function refresh(string $order): void
    {
        $items = $this->items($order);
        $total = '0';

        foreach ($items as $item) {
            if ($item['rejection_reason'] === '') {
                $total = Decimal::add($total, (string) $item['net_amount']);
            }
        }

        $status = ProcessStatus::of(array_map(static fn (array $item): array => [
            'rejected' => $item['rejection_reason'] !== '',
            'delivered' => $item['delivered'] === '1',
            'issued' => $item['issued'] === '1',
        ], $items));

        $this->db->run(
            'UPDATE sales_order SET total_net_amount = ?, overall_sd_process_status = ? WHERE sales_order = ?',
            [Decimal::money($total), $status->value, $order],
        );
    }
}
