<?php

declare(strict_types=1);

use App\Auth\Role;
use App\Auth\User;
use Crema\ControlDesk\Incidents\DiscrepancyType;
use Crema\ControlDesk\Incidents\Incident;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use Crema\ErpIntegration\Contracts\Exports;
use Crema\ErpIntegration\Outbox;
use Crema\Ordering\Contracts\Address;
use Crema\Ordering\Contracts\Checkout;
use Crema\Ordering\Contracts\Country;
use Crema\Ordering\Contracts\CustomerDetails;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\OrderSummary;
use Crema\Payments\WebhookSignature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use Tests\Support\FakeErp;

use function Pest\Laravel\call;

/** Replaces the ERP and fills the shop's stock copy. */
function fakeErp(): FakeErp
{
    $erp = new FakeErp;
    app()->instance(ErpGateway::class, $erp);
    app(ErpMirror::class)->refresh();

    return $erp;
}

/** Runs the simulator's own command line, as somebody on the ERP team would. */
function erp(string ...$arguments): string
{
    $process = new Process(
        ['php', (getenv('SIMULATOR_PATH') ?: '/simulator').'/bin/erp', ...$arguments],
        env: ['ERP_DATABASE' => getenv('ERP_TEST_DATABASE') ?: '/tmp/crema-erp-test.sqlite'],
    );

    return trim($process->mustRun()->getOutput());
}

/** A clean simulator with 204 bags of House Espresso, copied into the shop. */
function freshErp(): void
{
    erp('reset');
    erp('roast', 'GRN-BRA-01', 'ESP-HOUSE-250', '--kg=60', '--loss=15');
    app(ErpMirror::class)->refresh();
}

/** @param array<string, int> $lines */
function placeOrder(array $lines = ['ESP-HOUSE-250' => 2, 'FIL-ETHIO-1000' => 1], ?string $customer = null): OrderSummary
{
    return app(Checkout::class)->place($lines, new CustomerDetails(
        $customer ?? (string) Str::uuid7(), 'Test Customer', 'customer@example.com', new Address('Example Street', '1', null, '1000', 'Brussels', Country::Belgium),
    ));
}

function deliverPaymentWebhook(OrderSummary $order, string $eventId = 'evt_1', ?string $amount = null, ?string $signature = null): TestResponse
{
    $body = json_encode([
        'id' => $eventId, 'type' => 'payment.succeeded',
        'data' => ['order_number' => $order->number, 'amount' => $amount ?? $order->total()->amount, 'currency' => 'EUR'],
    ], JSON_THROW_ON_ERROR);
    $signature ??= app(WebhookSignature::class)->sign($body, now());

    return call('POST', '/webhooks/payments', server: [
        'HTTP_X_PAYMENT_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json',
    ], content: $body);
}

function runWorker(): void
{
    app(Outbox::class)->drain();
}

function paidOrder(): OrderSummary
{
    $order = placeOrder();
    deliverPaymentWebhook($order, "evt_{$order->number}")->assertOk();

    return $order;
}

function shopOrder(OrderSummary $order): OrderSummary
{
    return app(Orders::class)->find($order->number);
}

function exports(): Exports
{
    return app(Exports::class);
}

/** @return list<ErpSalesOrder> */
function erpOrdersFor(OrderSummary $order): array
{
    return app(ErpGateway::class)->findOrdersByReference($order->number);
}

function incident(DiscrepancyType $type): ?Incident
{
    return Incident::query()->with(['discrepancy', 'events'])->get()
        ->first(fn (Incident $incident) => $incident->discrepancy->type === $type);
}

function person(Role $role): User
{
    return User::query()->where('role', $role)->firstOrFail();
}

function setStock(string $sku, int $quantity): void
{
    DB::table('erp_stock')->updateOrInsert(['sku' => $sku], ['quantity' => $quantity, 'synced_at' => now()]);
}
