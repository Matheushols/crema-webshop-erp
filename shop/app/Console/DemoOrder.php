<?php

declare(strict_types=1);

namespace App\Console;

use Crema\Catalog\Contracts\Availability;
use Crema\ErpIntegration\Contracts\Exports;
use Crema\Ordering\Contracts\Address;
use Crema\Ordering\Contracts\Checkout;
use Crema\Ordering\Contracts\Country;
use Crema\Ordering\Contracts\CustomerDetails;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\OutOfStock;
use Crema\Payments\Contracts\PaymentProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/** The order of the worked example: two bags of House Espresso and one of Ethiopia Filter. */
final class DemoOrder extends Command
{
    private const array ITEMS = ['ESP-HOUSE-250' => 2, 'FIL-ETHIO-1000' => 1];

    protected $signature = 'demo:order
        {--pay : Deliver the payment event}
        {--repeat-event=1 : How many times the same event is delivered}
        {--wait=60 : Seconds to wait for stock, and then for the first export attempt}';

    protected $description = 'Place the example order, and optionally pay it';

    public function handle(
        Checkout $checkout,
        Availability $availability,
        PaymentProvider $provider,
        Exports $exports,
        Orders $orders,
    ): int {
        // The worker copies the ERP stock every 30 seconds, so a fresh roast takes a moment to show.
        $this->waitUntil(function () use ($availability): bool {
            $available = $availability->of(array_keys(self::ITEMS));

            return array_all(self::ITEMS, static fn (int $quantity, string $sku): bool => $available[$sku] >= $quantity);
        }, 'Waiting for the shop to see the ERP stock');

        try {
            $order = $checkout->place(self::ITEMS, new CustomerDetails(
                (string) Str::uuid7(), 'Demo Customer', 'demo@example.com', new Address('Example Street', '1', null, '1000', 'Brussels', Country::Belgium),
            ));
        } catch (OutOfStock $error) {
            $this->error("{$error->getMessage()} Roast some coffee in the ERP first.");

            return self::FAILURE;
        }
        $this->info("Order {$order->number}: items €{$order->itemsTotal->amount}, shipping €{$order->shippingTotal->amount}, total €{$order->total()->amount}");

        if (! $this->option('pay')) {
            return self::SUCCESS;
        }

        $event = $provider::eventIdFor($order->number);
        for ($delivery = 1; $delivery <= max(1, (int) $this->option('repeat-event')); $delivery++) {
            $status = $provider->deliver($order->number, $order->total(), $event);
            $this->line("Payment event {$event}, delivery {$delivery}: HTTP {$status}");
        }

        $this->waitUntil(
            static fn (): bool => $exports->attempts($order->number) > 0, 'Waiting for the worker to send the order to the ERP',
        );
        $now = $orders->find($order->number);
        $this->info("Order {$order->number} is {$now?->status->value}, ERP order ".($now->erpSalesOrder ?? 'not confirmed yet')
            .", after {$exports->attempts($order->number)} attempt(s).");

        return self::SUCCESS;
    }

    /** @param callable(): bool $condition */
    private function waitUntil(callable $condition, string $message): void
    {
        for ($second = 0; $second < (int) $this->option('wait'); $second++) {
            if ($condition()) {
                return;
            }
            if ($second === 0) {
                $this->line("{$message}...");
            }
            Sleep::for(1)->second();
        }
    }
}
