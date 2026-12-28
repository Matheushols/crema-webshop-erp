<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Crema\ErpIntegration\Contracts\ErpRefused;
use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use Crema\ErpIntegration\Contracts\ErpUnavailable;
use Crema\ErpIntegration\Contracts\Exports;
use Crema\ErpIntegration\Contracts\ExportStopped;
use Crema\ErpIntegration\Contracts\ExportStopReason;
use Crema\ErpIntegration\Contracts\OutboxStatus;
use Crema\Ordering\Contracts\OrderPaid;
use Crema\Ordering\Contracts\Orders;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use LogicException;

final readonly class Outbox implements Exports
{
    /** Minutes to wait after each failed attempt. The last one repeats. */
    private const array WAITS = [1, 5, 15, 60];

    public function __construct(
        private ConnectionInterface $db,
        private Orders $orders,
        private SendOrderToErp $send,
        private Dispatcher $events,
    ) {}

    /** Runs inside the payment transaction. The primary key makes a second export impossible to queue (BR06). */
    public function queue(OrderPaid $event): void
    {
        $this->db->table('erp_outbox')->insertOrIgnore([
            'order_number' => $event->orderNumber,
            'status' => OutboxStatus::Pending->value,
            'attempts' => 0,
            'next_attempt_at' => $event->paidAt,
        ]);
    }

    /** Sends everything that is due. Stops at the first sign that the ERP is away. */
    public function drain(int $limit = 50): int
    {
        for ($sent = 0; $sent < $limit; $sent++) {
            if ($this->sendNext() !== true) {
                break;
            }
        }

        return $sent;
    }

    /**
     * Takes one due order and sends it. The row stays locked meanwhile, so a second worker skips it,
     * and a worker that dies releases it.
     *
     * @return bool|null true: go on; false: the ERP is unavailable; null: nothing is due
     */
    public function sendNext(?string $orderNumber = null): ?bool
    {
        return $this->db->transaction(function () use ($orderNumber): ?bool {
            $query = $this->db->table('erp_outbox')
                ->where('status', OutboxStatus::Pending->value)
                ->where('next_attempt_at', '<=', now())
                ->orderBy('next_attempt_at')->orderBy('order_number')
                ->lock('for update skip locked');
            $row = ($orderNumber === null ? $query : $query->where('order_number', $orderNumber))->first();

            if ($row === null) {
                return null;
            }

            $number = is_string($row->order_number) ? $row->order_number : throw new LogicException('Broken outbox row.');
            $attempts = (is_numeric($row->attempts) ? (int) $row->attempts : 0) + 1;
            $order = $this->orders->find($number) ?? throw new LogicException("Order {$number} is missing.");

            try {
                $this->orders->markSentToErp($number, $this->send->handle($order));
                $this->update($number, ['status' => OutboxStatus::Sent->value, 'attempts' => $attempts, 'last_error' => null]);
            } catch (ErpUnavailable $error) {
                $wait = self::WAITS[min($attempts, count(self::WAITS)) - 1];
                $this->update($number, [
                    'attempts' => $attempts, 'last_error' => $error->getMessage(), 'next_attempt_at' => now()->addMinutes($wait),
                ]);

                return false;
            } catch (ErpRefused $error) {
                $this->stop($number, $attempts, $error->getMessage(), ExportStopReason::Refused, [
                    'erp_code' => $error->erpCode, 'erp_message' => $error->getMessage(),
                ]);
            } catch (DuplicateErpOrders $error) {
                $this->stop($number, $attempts, $error->getMessage(), ExportStopReason::Duplicated, [
                    'erp_orders' => array_map(static fn (ErpSalesOrder $found): array => [
                        'number' => $found->number, 'total' => $found->activeTotal->amount,
                    ], $error->orders),
                ]);
            }

            return true;
        });
    }

    public function status(string $orderNumber): ?OutboxStatus
    {
        $status = $this->db->table('erp_outbox')->where('order_number', $orderNumber)->value('status');

        return is_string($status) ? OutboxStatus::from($status) : null;
    }

    public function attempts(string $orderNumber): int
    {
        $attempts = $this->db->table('erp_outbox')->where('order_number', $orderNumber)->value('attempts');

        return is_numeric($attempts) ? (int) $attempts : 0;
    }

    public function sendAgain(string $orderNumber): void
    {
        $this->db->table('erp_outbox')->updateOrInsert(['order_number' => $orderNumber], [
            'status' => OutboxStatus::Pending->value, 'attempts' => 0, 'last_error' => null, 'next_attempt_at' => now(),
        ]);
        $this->sendNext($orderNumber);
    }

    public function overview(): array
    {
        $count = fn (OutboxStatus $status): int => $this->db->table('erp_outbox')->where('status', $status->value)->count();
        $oldest = $this->db->table('erp_outbox')->where('status', OutboxStatus::Pending->value)->min('order_number');

        return [
            'pending' => $count(OutboxStatus::Pending),
            'stopped' => $count(OutboxStatus::Stopped),
            'oldest_pending' => is_string($oldest) ? $oldest : null,
        ];
    }

    /** @param array<string, mixed> $evidence */
    private function stop(string $number, int $attempts, string $error, ExportStopReason $reason, array $evidence): void
    {
        $this->update($number, ['status' => OutboxStatus::Stopped->value, 'attempts' => $attempts, 'last_error' => $error]);
        $this->events->dispatch(new ExportStopped($number, $reason, $evidence));
    }

    /** @param array<string, mixed> $values */
    private function update(string $number, array $values): void
    {
        $this->db->table('erp_outbox')->where('order_number', $number)->update($values);
    }
}
