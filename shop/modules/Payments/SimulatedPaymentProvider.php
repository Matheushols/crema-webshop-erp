<?php

declare(strict_types=1);

namespace Crema\Payments;

use App\Support\Money;
use Crema\Payments\Contracts\PaymentProvider;
use Illuminate\Http\Client\Factory;

final readonly class SimulatedPaymentProvider implements PaymentProvider
{
    public function __construct(private Factory $http, private WebhookSignature $signature, private string $webhookUrl) {}

    public function deliver(string $orderNumber, Money $amount, string $eventId): int
    {
        $body = json_encode([
            'id' => $eventId,
            'type' => 'payment.succeeded',
            'data' => ['order_number' => $orderNumber, 'amount' => $amount->amount, 'currency' => 'EUR'],
        ], JSON_THROW_ON_ERROR);

        return $this->http->timeout(10)
            ->withHeaders([WebhookSignature::HEADER => $this->signature->sign($body, now())])
            ->withBody($body, 'application/json')
            ->post($this->webhookUrl)
            ->status();
    }

    public static function eventIdFor(string $orderNumber): string
    {
        return 'evt_'.substr(hash('sha256', $orderNumber), 0, 24);
    }
}
