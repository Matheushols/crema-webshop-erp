<?php

declare(strict_types=1);

use Crema\ControlDesk\Incidents\DiscrepancyType;
use Crema\ErpIntegration\Contracts\OutboxStatus;
use Crema\Ordering\Contracts\OrderStatus;
use Crema\Payments\WebhookSignature;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    fakeErp();
});

it('T01 turns five deliveries of an event into one payment and one export', function (): void {
    $order = placeOrder();
    $outcomes = array_map(fn () => deliverPaymentWebhook($order)->assertOk()->json('outcome'), range(1, 5));

    expect($outcomes)->toBe(['recorded', ...array_fill(0, 4, 'already_processed')])
        ->and(DB::table('payment_events')->count())->toBe(1)
        ->and(DB::table('erp_outbox')->count())->toBe(1)
        ->and(shopOrder($order)->status)->toBe(OrderStatus::Paid);
});

it('T08 refuses a wrong amount and saves nothing', function (): void {
    $order = placeOrder();
    deliverPaymentWebhook($order, amount: '1.00')->assertUnprocessable();

    expect(DB::table('payment_events')->count())->toBe(0)
        ->and(DB::table('erp_outbox')->count())->toBe(0)
        ->and(shopOrder($order)->status)->toBe(OrderStatus::Reserved);
});

it('T09 records a payment after the reservation expired and opens an incident', function (): void {
    $order = placeOrder();
    $this->travel(16)->minutes();
    deliverPaymentWebhook($order)->assertOk()->assertJson(['outcome' => 'needs_attention']);

    expect(DB::table('payment_events')->count())->toBe(1)
        ->and(exports()->status($order->number))->toBeNull()
        ->and(shopOrder($order)->status)->toBe(OrderStatus::Expired)
        ->and(incident(DiscrepancyType::LatePayment)->discrepancy->evidence['amount'])->toBe('47.95');
});

it('opens an incident for a second payment of the same order', function (): void {
    $order = paidOrder();
    deliverPaymentWebhook($order, 'evt_other')->assertOk()->assertJson(['outcome' => 'needs_attention']);

    expect(incident(DiscrepancyType::SecondPayment))->not->toBeNull()
        ->and(DB::table('erp_outbox')->count())->toBe(1);
});

it('checks the signature before anything else', function (): void {
    $order = placeOrder();
    $old = app(WebhookSignature::class)->sign('{}', now()->subMinutes(6));

    deliverPaymentWebhook($order, signature: '')->assertUnauthorized();
    deliverPaymentWebhook($order, signature: 't='.now()->getTimestamp().',v1='.str_repeat('0', 64))->assertUnauthorized();
    $this->call('POST', '/webhooks/payments', server: ['HTTP_X_PAYMENT_SIGNATURE' => $old], content: '{}')->assertUnauthorized();
    expect(DB::table('payment_events')->count())->toBe(0);
});

it('answers unknown orders, other events and malformed bodies', function (): void {
    $send = function (string $body) {
        return $this->call('POST', '/webhooks/payments', server: [
            'HTTP_X_PAYMENT_SIGNATURE' => app(WebhookSignature::class)->sign($body, now()),
        ], content: $body);
    };
    $event = fn (array $change) => json_encode(array_replace_recursive([
        'id' => 'evt', 'type' => 'payment.succeeded', 'data' => ['order_number' => 'CR-0', 'amount' => '1.00', 'currency' => 'EUR'],
    ], $change));

    $send($event([]))->assertNotFound();
    $send($event(['type' => 'payment.failed']))->assertOk()->assertJson(['outcome' => 'ignored']);
    $send($event(['data' => ['currency' => 'USD']]))->assertUnprocessable();
    $send($event(['data' => ['amount' => '1e9']]))->assertUnprocessable();
    $send('not json')->assertUnprocessable();
});

it('queues the export in the payment transaction', function (): void {
    $order = placeOrder();
    DB::statement('ALTER TABLE erp_outbox RENAME TO broken');

    deliverPaymentWebhook($order)->assertServerError();
    expect(DB::table('payment_events')->count())->toBe(0)
        ->and(shopOrder($order)->status)->toBe(OrderStatus::Reserved);
    DB::statement('ALTER TABLE broken RENAME TO erp_outbox');
    deliverPaymentWebhook($order)->assertOk();
    expect(exports()->status($order->number))->toBe(OutboxStatus::Pending);
});
