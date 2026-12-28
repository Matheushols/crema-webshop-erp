<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

/** The queue of orders on their way to the ERP. */
interface Exports
{
    public function status(string $orderNumber): ?OutboxStatus;

    public function attempts(string $orderNumber): int;

    /** Puts an order back in the queue and tries it at once. Safe: sending always searches first. */
    public function sendAgain(string $orderNumber): void;

    /** @return array{pending: int, stopped: int, oldest_pending: string|null} */
    public function overview(): array;
}
