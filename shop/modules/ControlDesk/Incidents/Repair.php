<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

use Crema\ControlDesk\Reconciliation\Comparison;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\ErpIntegration\Contracts\ErpRefused;
use Crema\ErpIntegration\Contracts\ErpUnavailable;
use Crema\ErpIntegration\Contracts\Exports;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\OrderStatus;

/** Follows the runbook, then compares again. Only a clean comparison closes the incident. */
final readonly class Repair
{
    public function __construct(
        private IncidentDesk $desk,
        private Orders $orders,
        private Exports $exports,
        private ErpGateway $erp,
        private ErpMirror $mirror,
        private Comparison $comparison,
    ) {}

    public function run(string $incidentId, string $keep = ''): void
    {
        $incident = Incident::query()->with('discrepancy')->findOrFail($incidentId);

        if ($incident->status !== IncidentStatus::Repairing) {
            return;
        }

        $type = $incident->discrepancy->type;
        $reference = $incident->discrepancy->reference;

        try {
            $this->act($incident, $type, $reference, $keep);
            $remaining = $this->remaining($type, $reference);
        } catch (ErpUnavailable|ErpRefused $error) {
            $this->desk->reopen($incident, "The repair did not finish: {$error->getMessage()}");

            return;
        }

        if ($remaining === []) {
            $this->desk->resolve($incident, in_array($type, [DiscrepancyType::LatePayment, DiscrepancyType::SecondPayment], true)
                ? 'Refund reference recorded.'
                : 'A new comparison is clean.');

            return;
        }

        $this->desk->reopen($incident, 'The difference remains: '.json_encode($remaining[0]->evidence, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function act(Incident $incident, DiscrepancyType $type, string $reference, string $keep): void
    {
        match ($type) {
            DiscrepancyType::MissingInErp, DiscrepancyType::RefusedByErp => $this->exports->sendAgain($reference),
            DiscrepancyType::DuplicateInErp => $this->keepOne($incident, $reference, $keep),
            DiscrepancyType::StatusDrift => $this->mirror->refresh(),
            default => null,
        };
    }

    private function keepOne(Incident $incident, string $reference, string $keep): void
    {
        $found = $this->erp->findOrdersByReference($reference);
        $kept = array_find($found, static fn ($order): bool => $order->number === $keep && $order->isActive());

        if ($kept === null) {
            // Rejecting the others now would leave the customer without any order.
            throw new ErpRefused('SHOP/002', "ERP order {$keep} is no longer active.");
        }

        foreach ($found as $order) {
            if ($order->number !== $keep && $order->isActive()) {
                $this->erp->rejectOrder($order);
                $this->desk->log($incident, IncidentDesk::SYSTEM, 'rejected', "Rejected every item of ERP order {$order->number}.");
            }
        }

        // Closes an export that stopped because of the duplicate, and links the order that was kept.
        $this->exports->sendAgain($reference);
    }

    /** @return list<Finding> */
    private function remaining(DiscrepancyType $type, string $reference): array
    {
        if ($type === DiscrepancyType::StockDrift) {
            return array_values(array_filter($this->comparison->stock(), static fn (Finding $finding): bool => $finding->reference === $reference));
        }

        $order = $this->orders->find($reference);

        // The money of an unexpected payment is outside both systems. There is nothing to compare.
        if ($order === null || $order->status === OrderStatus::Expired || $type === DiscrepancyType::SecondPayment) {
            return [];
        }

        return array_values(array_filter(
            $this->comparison->afterRepair($order),
            // A refused order is repaired only when nothing at all is left to compare.
            static fn (Finding $finding): bool => $finding->type === $type || $type === DiscrepancyType::RefusedByErp,
        ));
    }
}
