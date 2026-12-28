{{-- A cup from above and the bags on the counter. The middle stays in view when the panel gets wide or narrow. --}}
@props(['products'])
<svg {{ $attributes->class('art') }} viewBox="0 0 1000 560" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
<defs><radialGradient id="hero-coffee"><stop offset=".55" stop-color="#b9763f"/><stop offset=".86" stop-color="#8d4f26"/><stop offset="1" stop-color="#5f3015"/></radialGradient></defs>
<path fill="#ead7b7" d="M0 0h1000v560H0z"/><circle cx="600" cy="250" r="235" fill="#f5e9d1"/><path d="M0 410h1000v150H0z" fill="#b98a5b"/><path d="M0 410h1000v5H0z" fill="#d3a97c"/>
@foreach (array_values($products) as $index => $product)
<ellipse cx="{{ 512 + $index * 205 }}" cy="{{ 440 + $index * 6 }}" rx="118" ry="15" fill="#000" fill-opacity=".25"/>
<x-bag :sku="$product->sku" :name="$product->name" x="{{ 380 + $index * 205 }}" y="{{ 84 + $index * 6 }}" width="270" height="360" />
@endforeach
<g transform="translate(300 394) scale(.76)">
<ellipse cx="12" cy="18" rx="156" ry="152" fill="#000" fill-opacity=".25"/><circle r="150" fill="#f8f4ea"/><circle r="138" fill="none" stroke="#1f5a43" stroke-width="5"/>
<g transform="rotate(145)"><rect x="84" y="-15" width="62" height="30" rx="15" fill="#fff"/><rect x="100" y="-7" width="36" height="14" rx="7" fill="#e3dccb"/></g>
<circle cx="5" cy="8" r="99" fill="#000" fill-opacity=".14"/><circle r="97" fill="#fff"/><circle r="86" fill="url(#hero-coffee)"/>
<path fill="#fbeed6" d="M0 62C-46 34-64 4-50-20-38-40-10-34 0-14 10-34 38-40 50-20 64 4 46 34 0 62z"/>
<path d="M0 44C-28 24-40 6-33-9-25-23-7-17 0-1 7-17 25-23 33-9 40 6 28 24 0 44z" fill="#b9763f"/><path d="M0 29C-14 18-21 9-17 1-12-6-3-3 0 5 3-3 12-6 17 1 21 9 14 18 0 29z" fill="#fbeed6"/>
</g>
<x-art.bean x="452" y="474" turn="62" size=".8" /><x-art.bean x="500" y="488" turn="-24" size=".75" /><x-art.bean x="812" y="478" turn="105" size=".8" /><x-art.bean x="640" y="484" turn="48" size=".75" /><x-art.bean x="900" y="462" turn="20" size=".8" /><x-art.bean x="110" y="470" turn="50" size=".8" />
</svg>
