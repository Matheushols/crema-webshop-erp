<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Money;
use Crema\ErpIntegration\Contracts\ErpFulfilment;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use Crema\Ordering\Contracts\OrderSummary;

/** For tests about the shop itself. Tests about the integration use the real simulator. */
final class FakeErp implements ErpGateway
{
    /** @var array<string, ErpSalesOrder> */
    public array $orders = [];

    /** @var array<string, ErpFulfilment> */
    public array $fulfilment = [];

    /** @var list<array<string, int>> answers to stock(), the last one repeats */
    public array $stock = [['ESP-HOUSE-250' => 204, 'FIL-ETHIO-1000' => 40]];

    public function findOrdersByReference(string $reference): array
    {
        return $this->findOrdersInRange($reference, $reference);
    }

    public function findOrdersInRange(string $firstReference, string $lastReference): array
    {
        return array_values(array_filter(
            $this->orders, fn (ErpSalesOrder $order) => $order->reference >= $firstReference && $order->reference <= $lastReference,
        ));
    }

    public function createSalesOrder(OrderSummary $order): string
    {
        return $this->add($order->number, $order->itemsTotal->amount);
    }

    public function add(string $reference, string $total): string
    {
        $number = (string) (50412 + count($this->orders));
        $this->orders[$number] = new ErpSalesOrder($number, $reference, Money::of($total), ['10'], false);

        return $number;
    }

    public function rejectOrder(ErpSalesOrder $order): void
    {
        $this->orders[$order->number] = new ErpSalesOrder($order->number, $order->reference, Money::zero(), [], true);
    }

    public function fulfilment(ErpSalesOrder $order): ErpFulfilment
    {
        return $this->fulfilment[$order->number] ?? ErpFulfilment::Open;
    }

    public function stock(): array
    {
        return count($this->stock) > 1 ? array_shift($this->stock) : $this->stock[0];
    }
}
