<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

/** The outbox gave up on an order because a person has to look at it. */
final readonly class ExportStopped
{
    /** @param array<string, mixed> $evidence */
    public function __construct(public string $orderNumber, public ExportStopReason $reason, public array $evidence) {}
}
