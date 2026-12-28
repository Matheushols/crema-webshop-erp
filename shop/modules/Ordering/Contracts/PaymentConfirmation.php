<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use App\Support\Money;
use Carbon\CarbonInterface;

final readonly class PaymentConfirmation
{
    public function __construct(
        public string $eventId,
        public string $orderNumber,
        public Money $amount,
        public CarbonInterface $receivedAt,
    ) {}
}
