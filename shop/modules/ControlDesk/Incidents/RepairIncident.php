<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Only the worker reaches the ERP, so an approved repair runs here. */
final class RepairIncident implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $incidentId, public readonly string $keep = '') {}

    public function handle(Repair $repair): void
    {
        $repair->run($this->incidentId, $this->keep);
    }

    /** An incident never stays "repairing" because of a bug. */
    public function failed(?Throwable $error): void
    {
        $incident = Incident::query()->find($this->incidentId);

        if ($incident?->status === IncidentStatus::Repairing) {
            app(IncidentDesk::class)->reopen($incident, 'The repair failed: '.($error?->getMessage() ?? 'unknown error'));
        }
    }
}
