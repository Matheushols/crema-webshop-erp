<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

use App\Support\Money;

final readonly class ErpSalesOrder
{
    /** @param list<string> $activeItems numbers of the items that are not rejected */
    public function __construct(
        public string $number,
        public string $reference,
        public Money $activeTotal,
        public array $activeItems,
        public bool $completelyProcessed,
    ) {}

    /** An order whose items are all rejected no longer counts. */
    public function isActive(): bool
    {
        return $this->activeItems !== [];
    }
}
