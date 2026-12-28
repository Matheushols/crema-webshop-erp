<?php

declare(strict_types=1);

use App\Auth\Role;
use Crema\ControlDesk\Incidents\DiscrepancyType;
use Crema\ControlDesk\Incidents\Incident;
use Crema\ControlDesk\Incidents\IncidentStatus;
use Crema\ControlDesk\Reconciliation\Reconciler;
use Crema\ErpIntegration\Contracts\ErpFulfilment;
use Crema\ErpIntegration\HealthMonitor;
use Crema\Ordering\Contracts\OrderStatus;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->erp = fakeErp();
});

function reconcile(bool $skipRecent = false): void
{
    app(Reconciler::class)->run($skipRecent);
}

it('needs a sign-in, and the right role to act', function (): void {
    $this->get('/control')->assertRedirect('/control/login');
    $this->post('/control/login', ['email' => 'operations@crema.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('/control/login', ['email' => 'operations@crema.test', 'password' => 'test-password'])->assertRedirect('/control');

    $this->actingAs(person(Role::Catalogue))->post('/control/incidents/compare')->assertForbidden();
    $this->actingAs(person(Role::Operations))->patch('/control/products/ESP-HOUSE-250', ['price' => '1'])->assertForbidden();
});

it('shows every screen', function (): void {
    $this->artisan('prompts:evaluate', ['key' => 'payments-change', '--prompt-version' => 4])->assertSuccessful()->expectsOutputToContain('REJECTED');
    $order = paidOrder();
    runWorker();
    $this->erp->add($order->number, '43.00');
    reconcile();
    $incident = incident(DiscrepancyType::DuplicateInErp);
    $this->actingAs(person(Role::Operations));

    $this->get('/control')->assertOk()->assertSee('Order exists more than once');
    $this->get('/control/incidents')->assertOk()->assertSee($order->number);
    $this->get("/control/incidents/{$incident->id}")->assertOk()->assertSee('50413')->assertSee('Approve and run');
    $this->get('/control/prompts')->assertOk()->assertSee('REJECTED');
    $this->get('/control/prompts/payments-change')->assertOk()->assertSee('$0.1433')->assertSee('9 of 10');
    $this->get('/control/costs')->assertOk()->assertSee('recorded-example');
    $this->get('/control/products')->assertOk();
});

it('warns after 30 minutes without the ERP and keeps selling', function (): void {
    app(HealthMonitor::class)->failed('no answer');
    $this->actingAs(person(Role::Operations));
    $this->get('/control')->assertDontSee('has not answered since');
    $this->travel(31)->minutes();
    $this->get('/control')->assertSee('has not answered since');
    expect(placeOrder()->status)->toBe(OrderStatus::Reserved);
});

it('queues a missing order again by itself', function (): void {
    $order = paidOrder();
    runWorker();
    $this->erp->orders = []; // the ERP lost it
    $this->travel(29)->minutes();
    reconcile();
    expect(Incident::query()->count())->toBe(0);

    $this->travel(2)->minutes();
    reconcile();
    expect(erpOrdersFor($order))->toHaveCount(1)
        ->and(incident(DiscrepancyType::MissingInErp)->status)->toBe(IncidentStatus::Resolved);
});

it('follows the ERP when it is ahead', function (): void {
    $order = paidOrder();
    runWorker();
    $this->erp->fulfilment['50412'] = ErpFulfilment::Billed;
    reconcile();

    expect(shopOrder($order)->status)->toBe(OrderStatus::Completed)
        ->and(incident(DiscrepancyType::StatusDrift)->status)->toBe(IncidentStatus::Resolved);
});

it('never adjusts amounts, and closes only when the comparison is clean', function (): void {
    $order = paidOrder();
    $this->erp->add($order->number, '40.00');
    runWorker();
    reconcile();
    $incident = incident(DiscrepancyType::AmountMismatch);
    $approve = fn (array $form) => $this->actingAs(person(Role::Operations))->post("/control/incidents/{$incident->id}/approve", $form);

    $approve([])->assertSessionHas('refused');
    $approve(['note' => 'Asked the ERP team to correct the price'])->assertSessionHas('done');
    expect($incident->refresh()->status)->toBe(IncidentStatus::Open);

    $this->erp->orders = [];
    $this->erp->add($order->number, '43.00');
    $approve(['note' => 'Corrected']);
    expect($incident->refresh()->status)->toBe(IncidentStatus::Resolved)
        ->and($incident->approved_by)->toBe('operations@crema.test')
        ->and($incident->events->pluck('action')->all())->toBe(['opened', 'approved', 'reopened', 'approved', 'resolved']);
});

it('does not send again what the ERP team cancelled', function (): void {
    $order = paidOrder();
    runWorker();
    $this->erp->rejectOrder($this->erp->orders['50412']);
    $this->travel(31)->minutes();
    reconcile();

    expect($this->erp->orders)->toHaveCount(1)
        ->and(incident(DiscrepancyType::AmountMismatch))->not->toBeNull()
        ->and(incident(DiscrepancyType::MissingInErp))->toBeNull();
});

it('reports stock that differs after a refresh', function (): void {
    $this->erp->stock = [['ESP-HOUSE-250' => 204, 'FIL-ETHIO-1000' => 40], ['ESP-HOUSE-250' => 200, 'FIL-ETHIO-1000' => 40]];
    reconcile();

    expect(incident(DiscrepancyType::StockDrift)->discrepancy->evidence)->toBe(['shop_copy' => 204, 'erp_stock' => 200]);
});

it('opens one incident however often the difference is found, and skips recent orders', function (): void {
    $order = paidOrder();
    runWorker();
    $this->erp->add($order->number, '43.00');
    reconcile(skipRecent: true);
    expect(Incident::query()->count())->toBe(0);

    $this->travel(6)->minutes();
    reconcile(skipRecent: true);
    reconcile(skipRecent: true);
    expect(Incident::query()->count())->toBe(1)->and(DB::table('discrepancies')->count())->toBe(1);
});

it('records a refund for a late payment', function (): void {
    $order = placeOrder();
    $this->travel(16)->minutes();
    deliverPaymentWebhook($order);
    $incident = incident(DiscrepancyType::LatePayment);
    $this->actingAs(person(Role::Operations))->post("/control/incidents/{$incident->id}/approve", ['note' => 'Refund re_123']);

    expect($incident->refresh()->status)->toBe(IncidentStatus::Resolved)
        ->and($incident->events()->where('action', 'approved')->value('detail'))->toContain('re_123');
});
