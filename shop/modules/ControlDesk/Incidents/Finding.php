<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

/** One difference, with the evidence as it was found. */
final readonly class Finding
{
    /**
     * @param  string  $reference  an order number, or a SKU for stock
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(public DiscrepancyType $type, public string $reference, public array $evidence) {}
}
