<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use App\Support\Money;
use Carbon\CarbonInterface;

/** An order as other modules may see it. It carries no personal data. */
final readonly class OrderSummary
{
    /** @param list<OrderLineSummary> $lines */
    public function __construct(
        public string $number,
        public OrderStatus $status,
        public Money $itemsTotal,
        public Money $shippingTotal,
        public ?string $erpSalesOrder,
        public ?CarbonInterface $paidAt,
        public CarbonInterface $updatedAt,
        public array $lines,
    ) {}

    public function total(): Money
    {
        return $this->itemsTotal->plus($this->shippingTotal);
    }
}
