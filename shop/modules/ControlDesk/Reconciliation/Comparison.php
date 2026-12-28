<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Reconciliation;

use App\Support\Money;
use Crema\ControlDesk\Incidents\DiscrepancyType;
use Crema\ControlDesk\Incidents\Finding;
use Crema\ErpIntegration\Contracts\ErpFulfilment;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use Crema\Ordering\Contracts\OrderStatus;
use Crema\Ordering\Contracts\OrderSummary;

/** Compares shop and ERP through the ERP's API. It only looks: repairs are somebody else's job. */
final readonly class Comparison
{
    public function __construct(private ErpGateway $erp, private ErpMirror $mirror, private int $missingAfterMinutes) {}

    /**
     * @param  list<OrderSummary>  $orders  ordered by number
     * @return list<Finding>
     */
    public function orders(array $orders): array
    {
        if ($orders === []) {
            return [];
        }

        $byReference = [];
        foreach ($this->erp->findOrdersInRange($orders[0]->number, $orders[count($orders) - 1]->number) as $found) {
            $byReference[$found->reference][] = $found;
        }

        $findings = [];
        foreach ($orders as $order) {
            $findings = [...$findings, ...$this->compare($order, $byReference[$order->number] ?? [], $this->missingAfterMinutes)];
        }

        return $findings;
    }

    /**
     * One order, right after a repair: a missing ERP order counts at once.
     *
     * @return list<Finding>
     */
    public function afterRepair(OrderSummary $order): array
    {
        return $this->compare($order, $this->erp->findOrdersByReference($order->number), 0);
    }

    /** @return list<Finding> differences that a refresh did not remove */
    public function stock(): array
    {
        $this->mirror->refresh();
        $erp = $this->erp->stock();
        $findings = [];

        foreach ($this->mirror->stock() as $sku => $quantity) {
            if ($quantity !== ($erp[$sku] ?? 0)) {
                $findings[] = new Finding(DiscrepancyType::StockDrift, $sku, [
                    'shop_copy' => $quantity, 'erp_stock' => $erp[$sku] ?? 0,
                ]);
            }
        }

        return $findings;
    }

    /**
     * @param  list<ErpSalesOrder>  $found
     * @return list<Finding>
     */
    private function compare(OrderSummary $order, array $found, int $missingAfterMinutes): array
    {
        $finding = static fn (DiscrepancyType $type, array $evidence): array => [new Finding($type, $order->number, [
            'shop' => ['status' => $order->status->value, 'items_total' => $order->itemsTotal->amount, 'erp_sales_order' => $order->erpSalesOrder],
            'erp_orders' => array_map(static fn (ErpSalesOrder $erp): array => [
                'number' => $erp->number, 'total' => $erp->activeTotal->amount, 'active' => $erp->isActive(),
            ], $found),
            ...$evidence,
        ])];

        if ($found === []) {
            return $order->paidAt !== null && $order->paidAt->lessThanOrEqualTo(now()->subMinutes($missingAfterMinutes))
                ? $finding(DiscrepancyType::MissingInErp, ['paid_at' => $order->paidAt->toIso8601String()])
                : [];
        }

        $active = array_values(array_filter($found, static fn (ErpSalesOrder $erp): bool => $erp->isActive()));

        if (count($active) > 1) {
            return $finding(DiscrepancyType::DuplicateInErp, ['erp_orders' => array_map(static fn (ErpSalesOrder $erp): array => [
                'number' => $erp->number, 'total' => $erp->activeTotal->amount,
            ], $active)]);
        }

        // All items rejected means the ERP team cancelled it: that is a difference in amount, not a missing order.
        $erpTotal = ($active[0] ?? null)->activeTotal ?? Money::zero();

        if (! $erpTotal->equals($order->itemsTotal)) {
            return $finding(DiscrepancyType::AmountMismatch, ['erp_total' => $erpTotal->amount]);
        }

        $progress = in_array($order->status, [OrderStatus::SentToErp, OrderStatus::Shipped], true)
            ? $this->erp->fulfilment($active[0])
            : ErpFulfilment::Open;
        $ahead = match ($progress) {
            ErpFulfilment::Open => false,
            ErpFulfilment::Shipped => $order->status === OrderStatus::SentToErp,
            ErpFulfilment::Billed => true,
        };

        return $ahead ? $finding(DiscrepancyType::StatusDrift, ['erp_progress' => $progress->name]) : [];
    }
}
