<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Http;

use Crema\ControlDesk\Costs\Budget;
use Crema\ControlDesk\Incidents\Incident;
use Crema\ControlDesk\Incidents\IncidentStatus;
use Crema\ControlDesk\Prompts\Prompt;
use Crema\ControlDesk\Reconciliation\ReconciliationRun;
use Crema\ErpIntegration\Contracts\ErpHealth;
use Crema\ErpIntegration\Contracts\Exports;
use Illuminate\Contracts\View\View;

final readonly class OverviewController
{
    public function __invoke(ErpHealth $health, Exports $exports, Budget $budget): View
    {
        return view('control::overview', [
            'health' => $health,
            'exports' => $exports->overview(),
            'budget' => $budget,
            'incidents' => Incident::query()->with('discrepancy')->where('status', '!=', IncidentStatus::Resolved)->orderBy('opened_at')->get(),
            'runs' => ReconciliationRun::query()->orderByDesc('started_at')->limit(5)->get(),
            'prompts' => Prompt::query()->orderBy('key')->get(),
        ]);
    }
}
