<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\ErpIntegration\Contracts\ErpUnavailable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Also the heartbeat that notices when the ERP goes away and when it comes back. */
final class RefreshErpCopy implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function handle(ErpMirror $mirror): void
    {
        try {
            $mirror->refresh();
        } catch (ErpUnavailable) {
            // Already recorded by the health monitor. The shop goes on with its last copy.
        }
    }
}
