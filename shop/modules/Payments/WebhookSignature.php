<?php

declare(strict_types=1);

namespace Crema\Payments;

use Carbon\CarbonInterface;
use LogicException;
use SensitiveParameter;

/** "t=<unix time>,v1=<HMAC-SHA256 of time.body>". The time is signed too, so old events cannot be replayed. */
final readonly class WebhookSignature
{
    public const string HEADER = 'X-Payment-Signature';

    public function __construct(#[SensitiveParameter] private string $secret, private int $toleranceSeconds)
    {
        if ($secret === '') {
            throw new LogicException('PAYMENT_WEBHOOK_SECRET is not set.');
        }
    }

    public function sign(string $body, CarbonInterface $at): string
    {
        return "t={$at->getTimestamp()},v1=".$this->hash((string) $at->getTimestamp(), $body);
    }

    public function accepts(string $header, string $body, CarbonInterface $now): bool
    {
        if (preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', $header, $parts) !== 1) {
            return false;
        }

        return hash_equals($this->hash($parts[1], $body), $parts[2])
            && abs($now->getTimestamp() - (int) $parts[1]) <= $this->toleranceSeconds;
    }

    private function hash(string $time, string $body): string
    {
        return hash_hmac('sha256', "{$time}.{$body}", $this->secret);
    }
}
