<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DrainOutbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function handle(Outbox $outbox): void
    {
        $outbox->drain();
    }
}
