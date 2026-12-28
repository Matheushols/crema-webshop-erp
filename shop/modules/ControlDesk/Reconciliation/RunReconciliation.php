<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Reconciliation;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RunReconciliation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 900;

    public function handle(Reconciler $reconciler): void
    {
        $reconciler->run();
    }
}
