<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\BatchPicker;
use Crema\Erp\Domain\Clock;
use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\MovementLine;
use Crema\Erp\Domain\MovementType;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\NumberRanges;
use Crema\Erp\Persistence\SalesOrders;
use Crema\Erp\Persistence\StockLedger;

/** Posts movement 601, oldest batch first, and creates the billing document. All or nothing. */
final readonly class PostGoodsIssue
{
    public function __construct(
        private Database $db,
        private NumberRanges $numbers,
        private StockLedger $ledger,
        private SalesOrders $orders,
        private Clock $clock,
    ) {}

    /** @return string the material document */
    public function handle(string $delivery): string
    {
        return $this->db->transaction(function () use ($delivery): string {
            $header = $this->db->first('SELECT * FROM delivery WHERE delivery_document = ?', [$delivery])
                ?? throw DomainError::notFound("Delivery {$delivery} does not exist.");

            if ($header['goods_movement_status'] === 'C') {
                throw DomainError::documentStatus("The goods issue of delivery {$delivery} is already posted.");
            }

            $items = $this->db->all(
                'SELECT * FROM delivery_item WHERE delivery_document = ? ORDER BY CAST(delivery_item AS INTEGER)',
                [$delivery],
            );
            $lines = [];
            // SAP numbers batch split items from 900001. A reissue after a reversal continues the count.
            $split = max(900000, ...array_map(static fn (array $item): int => (int) $item['delivery_item'], $items)) + 1;
            $left = [];

            foreach ($items as $item) {
                $material = (string) $item['material'];
                $left[$material] ??= $this->ledger->batches($material);

                foreach (BatchPicker::pick($material, (string) $item['quantity'], $left[$material]) as $index => $pick) {
                    $lines[] = new MovementLine(MovementType::IssueForDelivery, $material, $pick['batch'], $pick['quantity']);

                    foreach ($left[$material] as $position => $batch) {
                        if ($batch['batch'] === $pick['batch']) {
                            $left[$material][$position]['quantity'] = Decimal::subtract($batch['quantity'], $pick['quantity']);
                        }
                    }

                    if ($index === 0) {
                        $this->db->run(
                            'UPDATE delivery_item SET batch = ?, quantity = ? WHERE delivery_document = ? AND delivery_item = ?',
                            [$pick['batch'], $pick['quantity'], $delivery, $item['delivery_item']],
                        );

                        continue;
                    }

                    $this->db->insert('delivery_item', [
                        ...$item, 'delivery_item' => (string) $split++,
                        'batch' => $pick['batch'], 'quantity' => $pick['quantity'],
                    ]);
                }
            }

            if ($lines === []) {
                throw DomainError::documentStatus("Delivery {$delivery} has no items.");
            }

            $document = $this->ledger->post($lines, delivery: $delivery)['document'];
            $this->db->run("UPDATE delivery SET goods_movement_status = 'C' WHERE delivery_document = ?", [$delivery]);
            $this->bill($delivery);
            $this->orders->refresh((string) $header['sales_order']);

            return $document;
        });
    }

    private function bill(string $delivery): void
    {
        $prices = $this->db->all(
            'SELECT d.quantity, i.net_price_amount FROM delivery_item d
             JOIN sales_order_item i USING (sales_order, sales_order_item) WHERE d.delivery_document = ?',
            [$delivery],
        );
        $total = array_reduce($prices, static fn (string $sum, array $row): string => Decimal::add(
            $sum, Decimal::multiply((string) $row['quantity'], (string) $row['net_price_amount']),
        ), '0');

        $this->db->insert('billing_document', [
            'billing_document' => $this->numbers->next('billing_document'),
            'delivery_document' => $delivery,
            'total_net_amount' => Decimal::money($total),
            'transaction_currency' => 'EUR',
            'creation_date' => $this->clock->today(),
        ]);
    }
}
