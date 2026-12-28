<?php

declare(strict_types=1);

use Crema\Catalog\Contracts\Availability;
use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\Ordering\Contracts\OutOfStock;

/* What must always hold, whatever the implementation. */

beforeEach(function (): void {
    freshErp();
});

it('exports an order once, however many times the payment event arrives', function (int $deliveries): void {
    $order = placeOrder(lines: ['ESP-HOUSE-250' => 2, 'FIL-ETHIO-1000' => 1]);

    foreach (range(1, $deliveries) as $ignored) {
        deliverPaymentWebhook($order, eventId: 'evt_1');
        runWorker();
    }

    expect(erpOrdersFor($order))->toHaveCount(1);
})->with([1, 2, 5]);

it('exports each order once under random failures, repeats and reordering', function (int $seed): void {
    mt_srand($seed);
    $orders = [placeOrder(['ESP-HOUSE-250' => 1]), placeOrder(['FIL-ETHIO-1000' => 1]), placeOrder(['ESP-HOUSE-250' => 3])];
    $deliveries = [...array_keys($orders), ...array_keys($orders), ...array_keys($orders)];
    shuffle($deliveries);

    foreach ($deliveries as $index) {
        match (mt_rand(0, 3)) {
            0 => erp('failure:set', 'lost_response', '--count=1'),
            1 => erp('failure:set', 'unavailable', '--count=1'),
            2 => erp('failure:set', 'csrf_expired', '--count=1'),
            default => null,
        };
        deliverPaymentWebhook($orders[$index], "evt_{$index}");
        runWorker();
        $this->travel(mt_rand(0, 3))->minutes();
    }

    erp('failure:clear');
    $this->travel(2)->hours();
    runWorker();

    foreach ($orders as $order) {
        expect(erpOrdersFor($order))->toHaveCount(1);
    }
})->with([1, 2, 3]);

it('never shows negative availability or sells more than there is', function (): void {
    mt_srand(7);
    $sold = 0;

    foreach (range(1, 25) as $ignored) {
        try {
            $order = placeOrder(['FIL-ETHIO-1000' => $quantity = mt_rand(1, 6)]);
            if (mt_rand(0, 1) === 1) {
                deliverPaymentWebhook($order, "evt_{$order->number}");
                runWorker();
                $sold += $quantity;
                if (mt_rand(0, 1) === 1) {
                    erp('order:ship', shopOrder($order)->erpSalesOrder);
                    app(ErpMirror::class)->refresh();
                }
            } else {
                $this->travel(16)->minutes(); // never paid
            }
        } catch (OutOfStock) {
        }
        expect(app(Availability::class)->of(['FIL-ETHIO-1000'])['FIL-ETHIO-1000'])->toBeGreaterThanOrEqual(0)
            ->and($sold)->toBeLessThanOrEqual(40);
    }
});
