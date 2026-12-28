<x-control title="Costs">
<section><dl class="facts"><div><dt>Billed this month</dt><dd>${{ number_format((float) $budget->spent(), 2) }}</dd></div><div><dt>Monthly budget</dt><dd>${{ $budget->limit }}</dd></div><div><dt>Used</dt><dd>{{ $budget->percentUsed() }}%</dd></div></dl></section>
<section class="scroll"><table><thead><tr><th>Prompt</th><th>Version</th><th>Model</th><th>Results</th><th class="num">Tokens in / out</th><th class="num">Total</th><th class="num">Per run</th><th class="num">Per accepted result</th></tr></thead><tbody>
@forelse ($lines as $line)<tr><td><a href="{{ route('control.prompt', $line['prompt']) }}">{{ $line['prompt'] }}</a></td><td>v{{ $line['version'] }}</td><td>{{ $line['model'] }}</td>
<td>@foreach ($line['results'] as $result => $part)<span class="tag {{ $result }}">{{ str_replace('_', ' ', $result) }} {{ $part['runs'] }}</span> @endforeach</td>
<td class="num">{{ number_format($line['input_tokens']) }} / {{ number_format($line['output_tokens']) }}</td><td class="num">${{ number_format((float) $line['cost'], 4) }}</td><td class="num">${{ $line['per_run'] }}</td><td class="num"><strong>{{ $line['per_accepted'] ? '$'.$line['per_accepted'] : 'Nothing accepted' }}</strong></td></tr>
@empty<tr><td colspan="8" class="soft">No AI runs yet. Evaluate a prompt version to see its cost.</td></tr>@endforelse</tbody></table></section>
<p class="soft">Runs of the recorded provider show example prices and are not billed, so they do not count against the budget.</p>
</x-control>
