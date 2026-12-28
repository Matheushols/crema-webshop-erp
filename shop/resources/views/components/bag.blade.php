@props(['sku', 'name'])
@php
    $filter = str_starts_with($sku, 'FIL');
    $size = str_ends_with($sku, '1000') ? '1 kg' : '250 g';
    $words = explode(' ', trim((string) preg_replace('/\s+[\d.]+\s*k?g$/', '', $name)), 2);
    $id = 'bag-'.Str::random(6);
@endphp
<svg {{ $attributes->class(['bag', 'bag-sun' => $filter]) }} viewBox="0 0 240 320" role="img" aria-label="Bag of {{ $name }}">
<defs>
<linearGradient id="{{ $id }}-shade"><stop offset="0" stop-opacity=".34"/><stop offset=".09" stop-opacity=".06"/><stop offset=".2" stop-color="#fff" stop-opacity=".2"/><stop offset=".36" stop-color="#fff" stop-opacity="0"/><stop offset=".74" stop-opacity="0"/><stop offset="1" stop-opacity=".36"/></linearGradient>
<clipPath id="{{ $id }}-body"><path d="M33 50C27 128 22 214 27 296q1 12 14 12h158q13 0 14-12c5-82 0-168-6-246z"/></clipPath>
</defs>
<g clip-path="url(#{{ $id }}-body)">
<path class="bag-body" d="M0 40h240v280H0z"/>
@if ($filter)
<g class="bag-print"><circle cx="120" cy="246" r="40"/><path d="M0 268l46-30 34 22 44-34 40 32 32-20 44 30v60H0z"/></g>
@else
<g class="bag-print-line"><circle cx="120" cy="300" r="34"/><circle cx="120" cy="300" r="54"/><circle cx="120" cy="300" r="74"/><circle cx="120" cy="300" r="94"/><circle cx="120" cy="300" r="114"/></g>
@endif
<path fill="url(#{{ $id }}-shade)" d="M0 40h240v280H0z"/>
<path d="M33 50 52 74 46 308M207 50l-19 24 6 234" fill="none" stroke="#000" stroke-opacity=".13" stroke-width="2"/>
</g>
<path class="bag-body" d="M33 16h174v36H33z"/><path fill="url(#{{ $id }}-shade)" d="M33 16h174v36H33z"/>
<path d="M33 22h174M33 27h174M33 32h174" stroke="#000" stroke-opacity=".16"/>
<path d="M27 42h186v10H27z" fill="#f4efe3"/><path d="M27 49h186v3H27z" fill="#000" fill-opacity=".14"/>
<circle cx="120" cy="76" r="6" fill="#000" fill-opacity=".28"/><circle cx="120" cy="76" r="2" fill="#fff" fill-opacity=".5"/>
<path d="M58 98h124v128H58z" fill="#000" fill-opacity=".14"/><path d="M56 95h128v128H56z" fill="#fbf8f0"/>
<path d="M62 101h116v116H62z" fill="none" class="bag-rule"/>
<g transform="translate(120 122) rotate(28)"><ellipse class="bag-body" rx="8.5" ry="12"/><path d="M1-12c-6 7 5 14-2 24" fill="none" stroke="#fbf8f0" stroke-width="2"/></g>
<text x="120" y="155" text-anchor="middle" font-size="19" font-weight="800">{{ $words[0] }}</text>
<text x="120" y="175" text-anchor="middle" font-size="19" font-weight="800">{{ $words[1] ?? '' }}</text>
<path d="M104 184h32" class="bag-rule"/>
<text x="120" y="201" text-anchor="middle" font-size="10.5" font-weight="600">Crema · {{ $size }}</text>
</svg>
