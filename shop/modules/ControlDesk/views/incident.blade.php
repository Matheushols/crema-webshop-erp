@use('Crema\ControlDesk\Incidents\IncidentStatus')
@php($type = $incident->discrepancy->type)
<x-control :title="$type->title()">
<p><span class="tag {{ $incident->severity->value }}">{{ $incident->severity->value }}</span> <span class="tag {{ $incident->status->value }}">{{ $incident->status->value }}</span> {{ $incident->discrepancy->reference }}, opened {{ $incident->opened_at->format('Y-m-d H:i') }}@if ($incident->approved_by), approved by {{ $incident->approved_by }}@endif</p>
<section><h2>Evidence, as it was found</h2><pre>{{ json_encode($incident->discrepancy->evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></section>
@if ($incident->status === IncidentStatus::Open)
<section><h2>Runbook</h2><p>{{ $type->repair() }}</p><p class="soft">Full steps: {{ $type->runbook() }}</p>
@if (auth()->user()->role === \App\Auth\Role::Operations)
<form class="stack" method="post" action="{{ route('control.approve', $incident->id) }}" data-once>@csrf
@if ($duplicates)<label>ERP order to keep<select name="keep">@foreach ($duplicates as $number)<option>{{ $number }}</option>@endforeach</select></label>@endif
<label>Note{{ $type->needsNote() ? '' : ' (optional)' }}<input name="note" maxlength="500" @required($type->needsNote())></label>
<div><button>Approve and run</button></div></form>
@else<p>Somebody with the Operations role approves this.</p>@endif</section>
@endif
<section><h2>Audit trail</h2><div class="scroll"><table><thead><tr><th>When</th><th>Who</th><th>What</th><th>Detail</th></tr></thead><tbody>
@foreach ($incident->events as $event)<tr><td>{{ $event->at->format('Y-m-d H:i:s') }}</td><td>{{ $event->actor }}</td><td>{{ $event->action }}</td><td>{{ $event->detail }}</td></tr>@endforeach</tbody></table></div></section>
</x-control>
