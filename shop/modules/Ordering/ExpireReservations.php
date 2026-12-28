<?php

declare(strict_types=1);

namespace Crema\Ordering;

use Crema\Ordering\Contracts\OrderStatus;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** BR03. Availability already ignores old reservations; this makes the status say so too. */
final class ExpireReservations implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function handle(): void
    {
        Order::query()
            ->where('status', OrderStatus::Reserved)
            ->where('reserved_until', '<', now())
            ->update(['status' => OrderStatus::Expired]);
    }
}
