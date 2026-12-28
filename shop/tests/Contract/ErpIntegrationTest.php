<?php

declare(strict_types=1);

use App\Auth\Role;
use Crema\ControlDesk\Incidents\DiscrepancyType;
use Crema\ControlDesk\Incidents\IncidentStatus;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\ErpIntegration\Contracts\OutboxStatus;
use Crema\ErpIntegration\RefreshErpCopy;
use Crema\Ordering\Contracts\OrderStatus;
use Illuminate\Support\Facades\DB;

/* Over HTTP against the real simulator, never against a mock. */

beforeEach(function (): void {
    freshErp();
});

it('sends an order without personal data and follows it to completion', function (): void {
    $order = paidOrder();
    runWorker();
    $sent = shopOrder($order);

    expect($sent->status)->toBe(OrderStatus::SentToErp)
        ->and($sent->erpSalesOrder)->toBe('50412')
        ->and(erpOrdersFor($order)[0]->activeTotal->amount)->toBe('43.00');

    erp('order:ship', '50412');
    app(ErpMirror::class)->refresh();

    expect(shopOrder($order)->status)->toBe(OrderStatus::Completed)
        ->and(app(ErpMirror::class)->stock())->toBe(['ESP-HOUSE-250' => 202, 'FIL-ETHIO-1000' => 39]);
});

it('T03 ends with one ERP order after a lost response', function (): void {
    $order = paidOrder();
    erp('failure:set', 'lost_response', '--service=API_SALES_ORDER_SRV', '--count=1');
    runWorker();
    expect(shopOrder($order)->status)->toBe(OrderStatus::Paid)
        ->and(exports()->status($order->number))->toBe(OutboxStatus::Pending)
        ->and(erpOrdersFor($order))->toHaveCount(1); // saved, although nobody told us

    runWorker();
    expect(shopOrder($order)->status)->toBe(OrderStatus::Paid); // not due yet
    $this->travel(61)->seconds();
    runWorker();

    expect(shopOrder($order)->status)->toBe(OrderStatus::SentToErp)
        ->and(shopOrder($order)->erpSalesOrder)->toBe('50412')
        ->and(erpOrdersFor($order))->toHaveCount(1);
});

it('T04 keeps selling while the ERP is down and sends everything on its return', function (): void {
    erp('failure:set', 'unavailable', '--minutes=150');
    $orders = [];

    foreach (range(1, 8) as $quarter) {
        $orders[] = paidOrder();
        runWorker();
        (new RefreshErpCopy)->handle(app(ErpMirror::class));
        $this->travel(15)->minutes();
    }
    expect(exports()->overview()['pending'])->toBe(8);

    erp('failure:clear');
    // The next heartbeat notices, and the next drain sends. No hourly wait.
    (new RefreshErpCopy)->handle(app(ErpMirror::class));
    runWorker();

    foreach ($orders as $order) {
        expect(shopOrder($order)->status)->toBe(OrderStatus::SentToErp)->and(erpOrdersFor($order))->toHaveCount(1);
    }
});

it('waits longer after each failure', function (): void {
    $order = paidOrder();
    erp('failure:set', 'unavailable', '--minutes=600');
    $waits = [];

    foreach (range(1, 6) as $attempt) {
        $this->travelTo(DB::table('erp_outbox')->value('next_attempt_at').' UTC');
        runWorker();
        $waits[] = (int) round(now()->diffInMinutes(DB::table('erp_outbox')->value('next_attempt_at').' UTC'));
    }

    expect($waits)->toBe([1, 5, 15, 60, 60, 60])->and(exports()->attempts($order->number))->toBe(6);
});

it('T05 renews an expired CSRF token and tries once more at once', function (): void {
    $first = paidOrder();
    runWorker(); // the gateway now holds a token
    $second = paidOrder();
    erp('failure:set', 'csrf_expired', '--count=1');
    runWorker();

    expect(shopOrder($second)->status)->toBe(OrderStatus::SentToErp)
        ->and(exports()->attempts($second->number))->toBe(1)
        ->and(erpOrdersFor($second))->toHaveCount(1);
});

it('T05 waits when the new token is refused too', function (): void {
    $order = paidOrder();
    erp('failure:set', 'csrf_expired');
    runWorker();

    expect(exports()->status($order->number))->toBe(OutboxStatus::Pending)->and(erpOrdersFor($order))->toBe([]);
});

it('T06 stops and opens an incident when the ERP refuses the order', function (): void {
    DB::table('products')->insert(['sku' => 'NEW-BLEND', 'name' => 'New', 'price' => '5.00', 'facts' => '', 'stored_text' => '']);
    setStock('NEW-BLEND', 5);
    $order = placeOrder(['NEW-BLEND' => 1]);
    deliverPaymentWebhook($order);
    runWorker();

    expect(exports()->status($order->number))->toBe(OutboxStatus::Stopped)
        ->and(incident(DiscrepancyType::RefusedByErp)->discrepancy->evidence['erp_code'])->toBe('CREMA/010');

    $this->travel(2)->hours();
    runWorker();
    expect(exports()->attempts($order->number))->toBe(1);
});

it('T14 and T15 find a duplicate typed in by hand and repair it', function (): void {
    $order = paidOrder();
    runWorker();
    expect(erp('order:rekey', $order->number))->toContain('50413');

    $this->travel(6)->minutes();
    $this->artisan('reconcile:run --skip-recent')->assertSuccessful()->expectsOutputToContain('CRITICAL');
    $incident = incident(DiscrepancyType::DuplicateInErp);
    $page = $this->actingAs(person(Role::Operations));

    $page->post("/control/incidents/{$incident->id}/approve", ['keep' => '99999'])->assertSessionHas('refused');
    $page->post("/control/incidents/{$incident->id}/approve", ['keep' => '50412'])->assertSessionHas('done');

    $active = array_filter(erpOrdersFor($order), fn ($found) => $found->isActive());
    expect(array_column($active, 'number'))->toBe(['50412'])
        ->and($incident->refresh()->status)->toBe(IncidentStatus::Resolved)
        ->and($incident->approved_by)->toBe('operations@crema.test')
        ->and($incident->events->map(fn ($event) => "{$event->actor}: {$event->action}")->all())->toBe([
            'system: opened', 'operations@crema.test: approved', 'system: rejected', 'system: resolved',
        ]);
});

it('stops when the duplicate appears before the shop knows its order arrived', function (): void {
    $order = paidOrder();
    erp('failure:set', 'lost_response', '--count=1');
    runWorker();
    erp('order:rekey', $order->number);
    $this->travel(61)->seconds();
    runWorker();
    $incident = incident(DiscrepancyType::DuplicateInErp);
    expect(exports()->status($order->number))->toBe(OutboxStatus::Stopped);

    $this->actingAs(person(Role::Operations))->post("/control/incidents/{$incident->id}/approve", ['keep' => '50412']);
    expect(shopOrder($order)->erpSalesOrder)->toBe('50412')
        ->and(exports()->status($order->number))->toBe(OutboxStatus::Sent)
        ->and($incident->refresh()->status)->toBe(IncidentStatus::Resolved);
});

it('gives up on a slow ERP instead of waiting', function (): void {
    $order = paidOrder();
    erp('failure:set', 'slow', '--delay=4000', '--count=1');
    $startedAt = microtime(true);
    runWorker();

    expect(microtime(true) - $startedAt)->toBeLessThan(3.5)
        ->and(exports()->status($order->number))->toBe(OutboxStatus::Pending);
});

it('reads more orders than one page of 200 holds', function (): void {
    $template = placeOrder();
    foreach (range(1, 201) as $ignored) {
        app(ErpGateway::class)->createSalesOrder($template);
    }

    expect(erpOrdersFor($template))->toHaveCount(201);
});
