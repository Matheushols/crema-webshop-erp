<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Reconciliation;

use Crema\ControlDesk\Incidents\DiscrepancyType;
use Crema\ControlDesk\Incidents\Finding;
use Crema\ControlDesk\Incidents\IncidentDesk;
use Crema\ControlDesk\Incidents\Repair;
use Crema\ErpIntegration\Contracts\ErpUnavailable;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\OrderSummary;

/** Finds what neither the tests nor the design can prevent, such as an order typed in twice by hand. */
final readonly class Reconciler
{
    public function __construct(
        private Orders $orders,
        private Comparison $comparison,
        private IncidentDesk $desk,
        private Repair $repair,
        private int $lookBackDays,
        private int $skipTouchedWithinMinutes,
    ) {}

    /** @param bool $skipRecent leaves out orders that may still be in progress */
    public function run(bool $skipRecent = true): ReconciliationRun
    {
        $orders = array_values(array_filter(
            $this->orders->paidSince(now()->subDays($this->lookBackDays)),
            fn (OrderSummary $order): bool => ! $skipRecent
                || $order->updatedAt->lessThanOrEqualTo(now()->subMinutes($this->skipTouchedWithinMinutes)),
        ));
        $run = ReconciliationRun::query()->create(['started_at' => now(), 'orders_checked' => 0, 'differences' => 0]);

        try {
            // Orders first: refreshing the stock also refreshes order progress and would hide a drift.
            $findings = $this->comparison->orders($orders);
            $this->report($findings, $run);
            $stock = $this->comparison->stock();
            $this->report($stock, $run);
            $run->fill(['orders_checked' => count($orders), 'differences' => count($findings) + count($stock)])->save();
        } catch (ErpUnavailable $error) {
            // Half a comparison proves nothing. The next run starts again.
            $run->fill(['error' => $error->getMessage()])->save();
        }

        return $run;
    }

    /** @param list<Finding> $findings */
    private function report(array $findings, ReconciliationRun $run): void
    {
        foreach ($findings as $finding) {
            // The outbox already stopped on this order and a person is on it.
            if ($finding->type === DiscrepancyType::MissingInErp && $this->desk->hasOpen(DiscrepancyType::RefusedByErp, $finding->reference)) {
                continue;
            }

            $incident = $this->desk->open($finding, $run->id);

            if ($incident !== null && $finding->type->repairsItself()) {
                $this->desk->startRepair($incident->id, IncidentDesk::SYSTEM);
                $this->repair->run($incident->id);
            }
        }
    }
}
