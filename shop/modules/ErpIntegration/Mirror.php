<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Crema\Catalog\Contracts\Products;
use Crema\Catalog\Contracts\StockOnHand;
use Crema\ErpIntegration\Contracts\ErpFulfilment;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\OrderStatus;
use Illuminate\Database\ConnectionInterface;

/** BR01: the ERP owns stock. This class copies it and nothing else writes it. */
final readonly class Mirror implements ErpMirror, StockOnHand
{
    public function __construct(
        private ConnectionInterface $db,
        private ErpGateway $erp,
        private Orders $orders,
        private Products $products,
    ) {}

    public function refresh(): void
    {
        // Progress first, stock second. If the ERP issues goods in between, the bags look
        // unavailable for a moment. The other order would offer bags that already left.
        $progress = $this->progress();
        $stock = $this->erp->stock();

        $this->db->transaction(function () use ($progress, $stock): void {
            foreach (array_keys($this->products->all()) as $sku) {
                $this->db->table('erp_stock')->updateOrInsert(['sku' => $sku], [
                    'quantity' => $stock[$sku] ?? 0, 'synced_at' => now(),
                ]);
            }
            foreach ($progress as $number => $status) {
                $this->orders->advanceTo((string) $number, $status);
            }
        });
    }

    public function stock(): array
    {
        return $this->read(array_keys($this->products->all()));
    }

    public function quantities(array $skus): array
    {
        return $this->read($skus);
    }

    /** @return array<string, OrderStatus> where the ERP says each open order is */
    private function progress(): array
    {
        $open = $this->orders->withStatus(OrderStatus::SentToErp, OrderStatus::Shipped);
        if ($open === []) {
            return [];
        }

        $byNumber = [];
        foreach ($this->erp->findOrdersInRange($open[0]->number, $open[count($open) - 1]->number) as $found) {
            $byNumber[$found->number] = $found;
        }

        $progress = [];
        foreach ($open as $order) {
            $found = $byNumber[$order->erpSalesOrder] ?? null;
            $status = $found instanceof ErpSalesOrder ? match ($this->erp->fulfilment($found)) {
                ErpFulfilment::Open => null,
                ErpFulfilment::Shipped => OrderStatus::Shipped,
                ErpFulfilment::Billed => OrderStatus::Completed,
            } : null;

            if ($status !== null && $status !== $order->status) {
                $progress[$order->number] = $status;
            }
        }

        return $progress;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    private function read(array $skus): array
    {
        $stock = array_fill_keys($skus, 0);
        foreach ($this->db->table('erp_stock')->whereIn('sku', $skus)->pluck('quantity', 'sku') as $sku => $quantity) {
            $stock[(string) $sku] = is_numeric($quantity) ? (int) $quantity : 0;
        }

        return $stock;
    }
}
