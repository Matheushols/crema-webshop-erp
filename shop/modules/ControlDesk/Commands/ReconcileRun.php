<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Commands;

use Crema\ControlDesk\Incidents\Incident;
use Crema\ControlDesk\Incidents\IncidentStatus;
use Crema\ControlDesk\Reconciliation\Reconciler;
use Illuminate\Console\Command;

final class ReconcileRun extends Command
{
    protected $signature = 'reconcile:run {--skip-recent : Leave out orders touched in the last minutes, as the scheduled run does}';

    protected $description = 'Compare the shop with the ERP and open incidents';

    public function handle(Reconciler $reconciler): int
    {
        // A person who asks for a comparison wants to see today's orders too.
        $run = $reconciler->run(skipRecent: (bool) $this->option('skip-recent'));

        if ($run->error !== null) {
            $this->error("The comparison did not finish: {$run->error}");

            return self::FAILURE;
        }
        $this->info("Compared {$run->orders_checked} orders and the stock. Differences: {$run->differences}.");

        $open = Incident::query()->with('discrepancy')->where('status', '!=', IncidentStatus::Resolved)->orderBy('opened_at')->get();
        foreach ($open as $incident) {
            $this->warn(strtoupper($incident->severity->value)." {$incident->discrepancy->reference}: {$incident->discrepancy->type->title()}");
            $this->line('  '.json_encode($incident->discrepancy->evidence, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $this->line("  Repair it at /control/incidents/{$incident->id}");
        }

        return self::SUCCESS;
    }
}
