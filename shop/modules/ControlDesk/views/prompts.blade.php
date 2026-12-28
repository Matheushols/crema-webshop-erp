<x-control title="Prompts">
@foreach ($prompts as $prompt)<section><h2><a href="{{ route('control.prompt', $prompt->key) }}">{{ $prompt->title }}</a></h2>
<p class="soft">{{ $prompt->key }}, {{ $prompt->kind->value }} prompt. Passes from {{ (int) round($prompt->pass_score * 100) }}%, with no critical failure.</p>
<p>@foreach ($prompt->versions as $version)v{{ $version->version }} <span class="tag {{ $version->status->value }}">{{ $version->status->value }}</span> @endforeach</p></section>@endforeach
</x-control>
