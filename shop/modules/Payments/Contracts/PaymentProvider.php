<?php

declare(strict_types=1);

namespace Crema\Payments\Contracts;

use App\Support\Money;

/** The simulated payment provider. It charges nobody and delivers signed events, as a real one would. */
interface PaymentProvider
{
    /** Delivers payment.succeeded to the shop's webhook. Returns the HTTP status of the answer. */
    public function deliver(string $orderNumber, Money $amount, string $eventId): int;

    /** One order, one payment, one event id: paying twice by accident is impossible. */
    public static function eventIdFor(string $orderNumber): string;
}
