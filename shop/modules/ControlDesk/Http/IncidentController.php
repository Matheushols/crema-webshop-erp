<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Http;

use App\Auth\User;
use Crema\ControlDesk\Incidents\Incident;
use Crema\ControlDesk\Incidents\IncidentDesk;
use Crema\ControlDesk\Incidents\RepairIncident;
use Crema\ControlDesk\Incidents\RepairRefused;
use Crema\ControlDesk\Reconciliation\RunReconciliation;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class IncidentController
{
    public function __construct(private IncidentDesk $desk) {}

    public function index(): View
    {
        return view('control::incidents', [
            'incidents' => Incident::query()->with('discrepancy')->orderByRaw('resolved_at IS NOT NULL')->orderByDesc('opened_at')->paginate(25),
        ]);
    }

    public function show(string $id): View
    {
        $incident = Incident::query()->with(['discrepancy', 'events'])->findOrFail($id);

        return view('control::incident', ['incident' => $incident, 'duplicates' => $this->desk->duplicates($incident)]);
    }

    public function approve(Request $request, string $id, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500'], 'keep' => ['nullable', 'string', 'max:10']]);
        $keep = $request->string('keep')->toString();

        try {
            $this->desk->startRepair($id, $user->email, $request->string('note')->toString(), $keep);
        } catch (RepairRefused $error) {
            return back()->with('refused', $error->getMessage());
        }
        RepairIncident::dispatch($id, $keep);

        return back()->with('done', 'Approved. The worker follows the runbook and compares again.');
    }

    public function compare(): RedirectResponse
    {
        RunReconciliation::dispatch();

        return back()->with('done', 'The comparison is queued. Reload in a few seconds.');
    }
}
