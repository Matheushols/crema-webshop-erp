<x-control title="Overview">
@if ($health->needsWarning())
<p class="msg warn" role="alert">The ERP has not answered since {{ $health->unavailableSince()->format('H:i') }}. The shop keeps selling, limited to the last known stock. Orders wait and are sent when it returns.</p>
@endif
@if ($budget->isReached())<p class="msg no" role="alert">The monthly AI budget is used up. Evaluations have stopped. The shop shows stored texts.</p>
@elseif ($budget->needsWarning())<p class="msg warn">{{ $budget->percentUsed() }}% of the monthly AI budget is used.</p>@endif
<section><dl class="facts">
<div><dt>ERP</dt><dd>{{ $health->unavailableSince() ? 'Not answering' : ($health->lastSuccessAt() ? 'Answering' : 'Not contacted yet') }}</dd></div>
<div><dt>Orders waiting for the ERP</dt><dd>{{ $exports['pending'] }}</dd></div>
<div><dt>Stopped exports</dt><dd>{{ $exports['stopped'] }}</dd></div>
<div><dt>AI spend this month</dt><dd>${{ number_format((float) $budget->spent(), 2) }} of ${{ $budget->limit }}</dd></div></dl></section>
<section><h2>Unresolved incidents</h2>@include('control::incident-table')</section>
<section><h2>Last comparisons with the ERP</h2>
@if (auth()->user()->role === \App\Auth\Role::Operations)<form method="post" action="{{ route('control.compare') }}">@csrf<button>Compare now</button></form>@endif
<div class="scroll"><table><thead><tr><th>Started</th><th class="num">Orders</th><th class="num">Differences</th><th>Result</th></tr></thead><tbody>
@forelse ($runs as $run)<tr><td>{{ $run->started_at->format('Y-m-d H:i') }}</td><td class="num">{{ $run->orders_checked }}</td><td class="num">{{ $run->differences }}</td><td>{{ $run->error ? 'Did not finish: '.$run->error : ($run->differences ? 'Differences found' : 'Clean') }}</td></tr>
@empty<tr><td colspan="4" class="soft">The first comparison runs within 15 minutes.</td></tr>@endforelse</tbody></table></div></section>
<section><h2>Active prompts</h2><table><tbody>@foreach ($prompts as $prompt)<tr><td><a href="{{ route('control.prompt', $prompt->key) }}">{{ $prompt->title }}</a></td><td>{{ $prompt->active_version ? 'v'.$prompt->active_version : 'None active' }}</td></tr>@endforeach</tbody></table></section>
</x-control>
