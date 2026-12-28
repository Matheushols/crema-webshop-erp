@use('App\Auth\Role')
@use('Crema\ControlDesk\Prompts\PromptStatus')
<x-control :title="$prompt->title">
<p class="soft">{{ $prompt->key }}. A version passes from {{ (int) round($prompt->pass_score * 100) }}%, and one failed critical case rejects it whatever the score.</p>
<section><h2>Versions compared</h2><div class="scroll"><table><thead><tr><th>Version</th><th>Status</th><th class="num">Cases passed</th><th class="num">Cost per run</th><th class="num">Cost per accepted result</th><th>Critical cases</th><th></th></tr></thead><tbody>
@foreach ($prompt->versions as $version)@php($run = $runs[$version->version] ?? null)@php($cost = $costs[$version->version] ?? null)
<tr><td>v{{ $version->version }}<br><span class="soft">{{ $version->author }}</span></td><td><span class="tag {{ $version->status->value }}">{{ $version->status->value }}</span>@if ($version->activated_by)<br><span class="soft">activated: {{ $version->activated_by }}</span>@endif</td>
<td class="num">{{ $run ? "{$run->passed} of {$run->total}" : 'Not evaluated' }}</td><td class="num">{{ $cost ? '$'.$cost['per_run'] : '' }}</td><td class="num"><strong>{{ $cost ? ($cost['per_accepted'] ? '$'.$cost['per_accepted'] : 'Nothing accepted') : '' }}</strong></td>
<td>{{ $run ? ($run->critical_failure ? 'Failed' : 'Passed') : '' }}</td><td>
@if (in_array(auth()->user()->role, [Role::PromptAuthor, Role::PromptApprover], true) && ! in_array($version->status, [PromptStatus::Rejected, PromptStatus::Evaluating], true))<form method="post" action="{{ route('control.evaluate', [$prompt->key, $version->version]) }}" data-once>@csrf<button class="quiet">Evaluate</button></form>@endif
@if (auth()->user()->role === Role::PromptApprover && $version->status->canBeActivated())<form method="post" action="{{ route('control.activate', [$prompt->key, $version->version]) }}" data-once>@csrf<button>Activate</button></form>@endif</td></tr>
@endforeach</tbody></table></div></section>
<section><h2>Results by case</h2><div class="scroll"><table><thead><tr><th>Case</th>@foreach ($prompt->versions as $version)<th>v{{ $version->version }}</th>@endforeach</tr></thead><tbody>
@foreach ($prompt->cases as $case)<tr><td>{{ $case->name }} @if ($case->critical)<span class="tag high">critical</span>@endif</td>
@foreach ($prompt->versions as $version)@php($result = ($runs[$version->version] ?? null)?->aiRuns->firstWhere('case_name', $case->name))<td>@if ($result)<span class="tag {{ $result->result->value }}">{{ str_replace('_', ' ', $result->result->value) }}</span>@if ($result->detail)<br><span class="soft">{{ $result->detail }}</span>@endif @endif</td>@endforeach</tr>@endforeach</tbody></table></div></section>
@foreach ($prompt->versions as $version)<section><details><summary>Text of v{{ $version->version }}. {{ $version->reason }}</summary><pre>{{ $version->body }}</pre></details></section>@endforeach
</x-control>
