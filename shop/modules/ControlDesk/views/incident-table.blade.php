<div class="scroll"><table><thead><tr><th>Severity</th><th>What</th><th>Reference</th><th>Status</th><th>Opened</th></tr></thead><tbody>
@forelse ($incidents as $incident)
<tr><td><span class="tag {{ $incident->severity->value }}">{{ $incident->severity->value }}</span></td><td><a href="{{ route('control.incident', $incident->id) }}">{{ $incident->discrepancy->type->title() }}</a></td><td>{{ $incident->discrepancy->reference }}</td><td><span class="tag {{ $incident->status->value }}">{{ $incident->status->value }}</span></td><td>{{ $incident->opened_at->format('Y-m-d H:i') }}</td></tr>
@empty
<tr><td colspan="5" class="soft">No incidents. The shop and the ERP agree.</td></tr>
@endforelse
</tbody></table></div>
