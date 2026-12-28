<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use Carbon\CarbonInterface;

/** Raised inside the payment transaction, so whatever a listener writes is saved with the payment or not at all. */
final readonly class OrderPaid
{
    public function __construct(public string $orderNumber, public CarbonInterface $paidAt) {}
}
