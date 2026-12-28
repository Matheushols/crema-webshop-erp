<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

/** Money arrived for an order that cannot use it. Raised inside the payment transaction. */
final readonly class UnexpectedPayment
{
    public function __construct(public PaymentConfirmation $payment, public PaymentEffect $effect) {}
}
