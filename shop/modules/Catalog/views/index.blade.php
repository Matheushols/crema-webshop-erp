@use('Crema\Catalog\Http\Presentation')
<x-shop title="Coffee, roasted every week" bleed>
<section class="split hero"><div class="panel leaf"><h1>Two coffees, roasted every week</h1><p>One for espresso, one for filter. We roast in small batches and sell what is on the shelf.</p><p class="actions"><a class="pill light" href="#coffee">Shop coffee</a><a class="pill outline" href="#brew">How to brew</a></p></div>
<div class="picture"><x-art.hero :products="$products" /></div></section>

<section class="band" id="coffee"><h2 class="title">Choose your coffee</h2>
<div class="shelf">
@foreach ($products as $product)
@php($look = Presentation::of($product->sku))
<article class="card"><a class="card-picture {{ $look->theme }}" href="{{ route('product', $product->sku) }}" tabindex="-1" aria-hidden="true"><x-bag :sku="$product->sku" :name="$product->name" /></a>
<div class="card-text"><div class="card-head"><h3><a href="{{ route('product', $product->sku) }}">{{ $product->name }}</a></h3><p class="price">{{ $product->price->format() }}</p></div>
<p>{{ $product->description }}</p>@include('catalog::roast')
@include('catalog::buy', ['available' => $available[$product->sku]])</div></article>
@endforeach
</div></section>

<section class="tiles" id="brew"><h2 class="title">How to brew it</h2>
@foreach ($products as $product)
@php($look = Presentation::of($product->sku))
<article @class(['split', 'flip' => $loop->even])><div class="picture"><x-dynamic-component :component="'art.'.$look->brew" /></div>
<div class="panel {{ $loop->even ? 'leaf' : 'cream' }}"><h3>{{ $look->method }}</h3><dl class="recipe">@foreach ($look->recipe as $what => $amount)<div><dt>{{ $what }}</dt><dd>{{ $amount }}</dd></div>@endforeach</dl><p>{{ $look->tip }}</p><p class="actions"><a class="pill outline" href="{{ route('product', $product->sku) }}">See {{ $product->name }}</a></p></div></article>
@endforeach
</section>

<section class="promise" id="roast"><h2 class="title">From the roaster to your order</h2>
<ol><li><h3>We roast a small batch</h3><p>Green coffee loses about 15% of its weight in the roaster. What is left is what we sell.</p></li>
<li><h3>The shelf is the limit</h3><p>When a batch is gone, the coffee shows as sold out until the next roast.</p></li>
<li><h3>Your bags are held</h3><p>At checkout we reserve them for 15 minutes, so nobody else can take them while you pay.</p></li></ol></section>
</x-shop>
