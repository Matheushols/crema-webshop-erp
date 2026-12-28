<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\Clock;
use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\ProcessStatus;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\MasterData;
use Crema\Erp\Persistence\NumberRanges;
use Crema\Erp\Persistence\SalesOrders;

/** Accepts a repeated customer reference, as the real system does by default. */
final readonly class CreateSalesOrder
{
    public const string WEBSHOP_PARTNER = '10100001';

    public function __construct(
        private Database $db,
        private NumberRanges $numbers,
        private MasterData $masterData,
        private SalesOrders $orders,
        private Clock $clock,
    ) {}

    /** @param list<array{material: string, quantity: string, price: string}> $items */
    public function handle(string $soldTo, string $reference, string $currency, array $items): string
    {
        if ($items === []) {
            throw DomainError::invalid('A sales order needs at least one item.');
        }
        if ($reference === '' || strlen($reference) > 35) {
            throw DomainError::invalid('PurchaseOrderByCustomer must have 1 to 35 characters.');
        }
        if ($currency !== 'EUR') {
            throw DomainError::invalid('Only EUR is configured.');
        }

        return $this->db->transaction(function () use ($soldTo, $reference, $currency, $items): string {
            $this->masterData->requirePartner($soldTo);
            $order = $this->numbers->next('sales_order');

            $this->db->insert('sales_order', [
                'sales_order' => $order,
                'sales_order_type' => 'OR',
                'sales_organization' => 'CR01',
                'distribution_channel' => '10',
                'organization_division' => '00',
                'sold_to_party' => $soldTo,
                'purchase_order_by_customer' => $reference,
                'total_net_amount' => '0.00',
                'transaction_currency' => $currency,
                'overall_sd_process_status' => ProcessStatus::NotStarted->value,
                'creation_date' => $this->clock->today(),
            ]);

            foreach ($items as $index => $item) {
                $product = $this->masterData->product($item['material']);

                if ($product['product_type'] !== 'FERT') {
                    throw DomainError::invalid("Material {$item['material']} is not for sale.");
                }
                if (Decimal::compare($item['price'], '0') < 0) {
                    throw DomainError::invalid('NetPriceAmount cannot be negative.');
                }

                $quantity = Decimal::positive($item['quantity'], 'RequestedQuantity');

                if ($product['base_unit'] === 'EA' && str_contains($quantity, '.')) {
                    throw DomainError::invalid("{$item['material']} is sold in whole units.");
                }

                $this->db->insert('sales_order_item', [
                    'sales_order' => $order,
                    'sales_order_item' => (string) (($index + 1) * 10),
                    'material' => $item['material'],
                    'requested_quantity' => $quantity,
                    'requested_quantity_unit' => $product['base_unit'],
                    'net_price_amount' => Decimal::money($item['price']),
                    'net_amount' => Decimal::money(Decimal::multiply($quantity, Decimal::money($item['price']))),
                ]);
            }

            $this->orders->refresh($order);

            return $order;
        });
    }

    /** What an unsure colleague does: types the same order in again. Creates a realistic duplicate. */
    public function rekey(string $orderOrReference): string
    {
        $source = $this->db->first(
            'SELECT * FROM sales_order WHERE sales_order = ?1 OR purchase_order_by_customer = ?1
             ORDER BY CAST(sales_order AS INTEGER) LIMIT 1',
            [$orderOrReference],
        ) ?? throw DomainError::notFound("No sales order or customer reference {$orderOrReference}.");

        $items = array_map(static fn (array $item): array => [
            'material' => (string) $item['material'],
            'quantity' => (string) $item['requested_quantity'],
            'price' => (string) $item['net_price_amount'],
        ], $this->orders->items((string) $source['sales_order']));

        return $this->handle(
            (string) $source['sold_to_party'],
            (string) $source['purchase_order_by_customer'],
            (string) $source['transaction_currency'],
            $items,
        );
    }
}
