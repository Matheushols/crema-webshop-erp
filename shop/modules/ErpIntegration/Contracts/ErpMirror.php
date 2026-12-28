<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

/** The shop's copy of what the ERP owns. */
interface ErpMirror
{
    /** Copies stock and order progress from the ERP. */
    public function refresh(): void;

    /** @return array<string, int> the shop's copy, by SKU */
    public function stock(): array;
}
