<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

use Crema\ErpIntegration\Contracts\ExportStopped;
use Crema\ErpIntegration\Contracts\ExportStopReason;
use Crema\Ordering\Contracts\PaymentEffect;
use Crema\Ordering\Contracts\UnexpectedPayment;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/** Opens, approves and closes incidents, and writes the audit trail. */
final readonly class IncidentDesk
{
    public const string SYSTEM = 'system';

    public function __construct(private ConnectionInterface $db) {}

    /** The same difference never opens a second incident while the first is unresolved. */
    public function open(Finding $finding, ?string $runId = null): ?Incident
    {
        return $this->db->transaction(function () use ($finding, $runId): ?Incident {
            $key = $this->key($finding->type, $finding->reference);
            $incidentId = (string) Str::uuid7();

            if (Incident::query()->where('open_key', $key)->exists()) {
                return null;
            }

            $discrepancy = Discrepancy::query()->create([
                'run_id' => $runId, 'type' => $finding->type, 'reference' => $finding->reference, 'evidence' => $finding->evidence,
            ]);
            $inserted = $this->db->table('incidents')->insertOrIgnore([
                'id' => $incidentId, 'discrepancy_id' => $discrepancy->id, 'open_key' => $key,
                'severity' => $finding->type->severity()->value, 'status' => IncidentStatus::Open->value, 'opened_at' => now(),
            ]);

            if ($inserted === 0) {
                // Another process opened it a moment ago.
                $discrepancy->delete();

                return null;
            }

            $incident = Incident::query()->findOrFail($incidentId);
            $this->log($incident, self::SYSTEM, 'opened', $finding->type->title());

            return $incident;
        });
    }

    public function hasOpen(DiscrepancyType $type, string $reference): bool
    {
        return Incident::query()->where('open_key', $this->key($type, $reference))->exists();
    }

    /** BR11: a named person approves. Only the system's own harmless repairs go without one. */
    public function startRepair(string $incidentId, string $approver, string $note = '', string $keep = ''): Incident
    {
        return $this->db->transaction(function () use ($incidentId, $approver, $note, $keep): Incident {
            $incident = Incident::query()->with('discrepancy')->lockForUpdate()->findOrFail($incidentId);
            $type = $incident->discrepancy->type;

            if ($incident->status !== IncidentStatus::Open) {
                throw new RepairRefused('This incident is already '.strtolower($incident->status->value).'.');
            }
            if ($approver === self::SYSTEM && ! $type->repairsItself()) {
                throw new RepairRefused('This repair needs a named approver.');
            }
            if ($approver !== self::SYSTEM && $type->needsNote() && trim($note) === '') {
                throw new RepairRefused('Say what was done, or the refund reference.');
            }
            if ($type === DiscrepancyType::DuplicateInErp && ! in_array($keep, $this->duplicates($incident), true)) {
                throw new RepairRefused('Choose which ERP order to keep.');
            }

            $incident->fill(['status' => IncidentStatus::Repairing, 'approved_by' => $approver])->save();
            $this->log($incident, $approver, 'approved', trim(
                $type->repair().($keep === '' ? '' : " Keep {$keep}.").(trim($note) === '' ? '' : ' Note: '.trim($note)),
            ));

            return $incident;
        });
    }

    public function resolve(Incident $incident, string $resolution): void
    {
        $incident->fill([
            'status' => IncidentStatus::Resolved, 'resolution' => $resolution, 'resolved_at' => now(), 'open_key' => null,
        ])->save();
        $this->log($incident, self::SYSTEM, 'resolved', $resolution);
    }

    public function reopen(Incident $incident, string $why): void
    {
        $incident->fill(['status' => IncidentStatus::Open])->save();
        $this->log($incident, self::SYSTEM, 'reopened', $why);
    }

    public function log(Incident $incident, string $actor, string $action, string $detail): void
    {
        IncidentEvent::query()->create([
            'incident_id' => $incident->id, 'at' => now(), 'actor' => $actor, 'action' => $action, 'detail' => $detail,
        ]);
    }

    /** @return list<string> the ERP orders in the evidence of a duplicate */
    public function duplicates(Incident $incident): array
    {
        $orders = $incident->discrepancy->evidence['erp_orders'] ?? [];
        $numbers = [];
        foreach (is_array($orders) ? $orders : [] as $order) {
            if (is_array($order) && is_string($order['number'] ?? null)) {
                $numbers[] = $order['number'];
            }
        }

        return $numbers;
    }

    public function whenExportStopped(ExportStopped $event): void
    {
        $this->open(new Finding(match ($event->reason) {
            ExportStopReason::Refused => DiscrepancyType::RefusedByErp,
            ExportStopReason::Duplicated => DiscrepancyType::DuplicateInErp,
        }, $event->orderNumber, $event->evidence));
    }

    /** Money was received that no order can use. */
    public function whenPaymentIsUnexpected(UnexpectedPayment $event): void
    {
        $this->open(new Finding(
            $event->effect === PaymentEffect::ArrivedAfterExpiry ? DiscrepancyType::LatePayment : DiscrepancyType::SecondPayment,
            $event->payment->orderNumber,
            [
                'payment_event' => $event->payment->eventId,
                'amount' => $event->payment->amount->amount,
                'received_at' => $event->payment->receivedAt->toIso8601String(),
            ],
        ));
    }

    private function key(DiscrepancyType $type, string $reference): string
    {
        return "{$type->value}:{$reference}";
    }
}
