<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

class Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    final public function today(): string
    {
        return $this->now()->format('Y-m-d');
    }
}
