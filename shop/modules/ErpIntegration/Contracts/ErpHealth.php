<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

use Carbon\CarbonInterface;

interface ErpHealth
{
    /** Null while the ERP answers. */
    public function unavailableSince(): ?CarbonInterface;

    public function lastSuccessAt(): ?CarbonInterface;

    /** True after 30 minutes without the ERP: the shop is selling from its last known stock. */
    public function needsWarning(): bool;
}
