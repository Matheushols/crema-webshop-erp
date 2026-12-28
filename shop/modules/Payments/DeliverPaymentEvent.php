<?php

declare(strict_types=1);

namespace Crema\Payments;

use App\Support\Money;
use Crema\Payments\Contracts\PaymentProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/** Plays the provider's side after the customer pays: like a real one, it tries again if the shop does not answer. */
final class DeliverPaymentEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [2, 10, 60, 300];

    public function __construct(public readonly string $orderNumber, public readonly string $amount) {}

    public function handle(PaymentProvider $provider): void
    {
        $status = $provider->deliver($this->orderNumber, Money::of($this->amount), $provider::eventIdFor($this->orderNumber));

        if ($status >= 500) {
            throw new RuntimeException("The shop answered {$status} to a payment event.");
        }
    }
}
