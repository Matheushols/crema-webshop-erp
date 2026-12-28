<?php

declare(strict_types=1);

namespace Crema\Erp\Tests;

use Crema\Erp\Domain\Clock;

final class FixedClock extends Clock
{
    public function __construct(private \DateTimeImmutable $now = new \DateTimeImmutable('2027-03-11 09:02:00 UTC')) {}

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $interval): void
    {
        $this->now = $this->now->modify($interval);
    }
}
