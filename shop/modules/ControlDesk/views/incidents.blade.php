<x-control title="Incidents"><section>@include('control::incident-table')</section>
<p>@if ($incidents->previousPageUrl())<a href="{{ $incidents->previousPageUrl() }}">Newer</a>@endif @if ($incidents->nextPageUrl())<a href="{{ $incidents->nextPageUrl() }}">Older</a>@endif</p></x-control>
