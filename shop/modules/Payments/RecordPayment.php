<?php

declare(strict_types=1);

namespace Crema\Payments;

use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\PaymentConfirmation;
use Crema\Ordering\Contracts\PaymentEffect;
use Illuminate\Database\ConnectionInterface;

final readonly class RecordPayment
{
    public function __construct(private ConnectionInterface $db, private Orders $orders) {}

    /**
     * Safe to call any number of times with the same event (BR05).
     *
     * The order raises OrderPaid inside this transaction, and the ERP module answers by queueing
     * the export. Payment, order and outbox row are saved together or not at all.
     */
    public function handle(PaymentConfirmation $payment): PaymentOutcome
    {
        return $this->db->transaction(function () use ($payment): PaymentOutcome {
            if ($this->orders->find($payment->orderNumber) === null) {
                throw new UnknownOrder("Order {$payment->orderNumber} does not exist.");
            }

            $inserted = $this->db->table('payment_events')->insertOrIgnore([
                'provider_event_id' => $payment->eventId,
                'order_number' => $payment->orderNumber,
                'amount' => $payment->amount->amount,
                'received_at' => $payment->receivedAt,
            ]);

            if ($inserted === 0) {
                return PaymentOutcome::AlreadyProcessed;
            }

            // Refuses a wrong amount with an exception, which rolls back the event as well.
            return $this->orders->applyPayment($payment) === PaymentEffect::OrderPaid
                ? PaymentOutcome::Recorded
                : PaymentOutcome::NeedsAttention;
        });
    }
}
