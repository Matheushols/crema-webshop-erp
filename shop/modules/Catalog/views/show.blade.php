@use('Crema\Catalog\Http\Presentation')
@php($look = Presentation::of($product->sku))
<x-shop :title="$product->name" bleed>
<section class="product"><div class="product-in"><div class="halo {{ $look->theme }}"><x-bag :sku="$product->sku" :name="$product->name" /></div>
<div><p class="back"><a href="{{ route('shop') }}#coffee">All coffee</a></p><h1>{{ $product->name }}</h1><p class="lead">{{ $product->description }}</p>@include('catalog::roast')<p class="price">{{ $product->price->format() }}</p>
@include('catalog::buy')</div></div></section>
<section class="band details"><div><h2>In the cup</h2><ul class="notes">@foreach ($look->notes as $note)<li>{{ $note }}</li>@endforeach</ul><p>Whole beans. Grind them just before you brew.</p></div>
<div><h2>{{ $look->method }}</h2><dl class="recipe">@foreach ($look->recipe as $what => $amount)<div><dt>{{ $what }}</dt><dd>{{ $amount }}</dd></div>@endforeach</dl><p>{{ $look->tip }}</p></div></section>
@foreach ($others as $other)
@php($theirs = Presentation::of($other->sku))
<section class="tiles"><article class="split flip"><a class="picture {{ $theirs->theme }}" href="{{ route('product', $other->sku) }}" tabindex="-1" aria-hidden="true"><x-bag :sku="$other->sku" :name="$other->name" /></a>
<div class="panel cream"><h2>Also on the shelf: {{ $other->name }}</h2><p>{{ $other->description }}</p><p class="actions"><a class="pill outline" href="{{ route('product', $other->sku) }}">See this coffee</a></p></div></article></section>
@endforeach
</x-shop>
