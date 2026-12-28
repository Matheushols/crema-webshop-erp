<?php

declare(strict_types=1);

namespace Crema\Ordering;

use Carbon\CarbonInterface;
use Crema\Catalog\Contracts\CommittedQuantities;
use Crema\Ordering\Contracts\OrderPaid;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\OrderStatus;
use Crema\Ordering\Contracts\OrderSummary;
use Crema\Ordering\Contracts\PaymentConfirmation;
use Crema\Ordering\Contracts\PaymentEffect;
use Crema\Ordering\Contracts\UnexpectedPayment;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final readonly class EloquentOrders implements CommittedQuantities, Orders
{
    public function __construct(private ConnectionInterface $db, private Dispatcher $events) {}

    public function find(string $number): ?OrderSummary
    {
        return Order::query()->with('lines')->find($number)?->summary();
    }

    public function withStatus(OrderStatus ...$statuses): array
    {
        return $this->summaries(Order::query()->whereIn('status', $statuses));
    }

    public function paidSince(CarbonInterface $since): array
    {
        return $this->summaries(Order::query()->where('paid_at', '>=', $since));
    }

    public function applyPayment(PaymentConfirmation $payment): PaymentEffect
    {
        $order = Order::query()->lockForUpdate()->findOrFail($payment->orderNumber);
        $effect = $order->markPaid($payment);
        $order->save();

        $this->events->dispatch($effect === PaymentEffect::OrderPaid
            ? new OrderPaid($order->number, $payment->receivedAt)
            : new UnexpectedPayment($payment, $effect));

        return $effect;
    }

    public function markSentToErp(string $number, string $erpSalesOrder): void
    {
        $this->change($number, static fn (Order $order) => $order->markSentToErp($erpSalesOrder));
    }

    public function advanceTo(string $number, OrderStatus $status): void
    {
        $this->change($number, static function (Order $order) use ($status): void {
            $path = [OrderStatus::SentToErp, OrderStatus::Shipped, OrderStatus::Completed];

            foreach ($path as $step) {
                if ($order->status === $status) {
                    return;
                }
                if ($order->status->canBecome($step)) {
                    $order->moveTo($step);
                }
            }
        });
    }

    /** Reserved orders count only while their 15 minutes last, whether or not the expiry job has run. */
    public function quantities(array $skus): array
    {
        $rows = $this->db->table('order_lines')
            ->join('orders', 'orders.number', '=', 'order_lines.order_number')
            ->whereIn('order_lines.sku', $skus)
            ->where(function (QueryBuilder $query): void {
                $query->whereIn('orders.status', [OrderStatus::Paid->value, OrderStatus::SentToErp->value])
                    ->orWhere(function (QueryBuilder $query): void {
                        $query->where('orders.status', OrderStatus::Reserved->value)
                            ->where('orders.reserved_until', '>=', now());
                    });
            })
            ->groupBy('order_lines.sku')
            ->selectRaw('order_lines.sku, SUM(order_lines.quantity) AS quantity')
            ->pluck('quantity', 'sku');

        return $rows->map(static fn (mixed $quantity): int => is_numeric($quantity) ? (int) $quantity : 0)->all();
    }

    /** @param callable(Order): mixed $change */
    private function change(string $number, callable $change): void
    {
        $this->db->transaction(static function () use ($number, $change): void {
            $order = Order::query()->lockForUpdate()->findOrFail($number);
            $change($order);
            $order->save();
        });
    }

    /**
     * @param  Builder<Order>  $query
     * @return list<OrderSummary>
     */
    private function summaries(Builder $query): array
    {
        return array_values($query->with('lines')->orderBy('number')->get()
            ->map(static fn (Order $order): OrderSummary => $order->summary())->all());
    }
}
