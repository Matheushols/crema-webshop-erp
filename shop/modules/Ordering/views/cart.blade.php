<x-shop title="Cart">
@if ($lines === [])
<div class="empty"><svg viewBox="0 0 24 24" width="72" height="72" aria-hidden="true"><path d="M5 8h14l1 13H4zM8.5 10V7a3.5 3.5 0 0 1 7 0v3" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round" stroke-linecap="round"/></svg>
<h1>Your cart is empty</h1><p>Choose one of our two coffees to get started.</p><p><a class="pill" href="{{ route('shop') }}#coffee">Choose a coffee</a></p></div>
@else
<h1>Your cart</h1>
<div class="columns"><ul class="lines">
@foreach ($lines as $line)
@php($product = $line['product'])
<li><a class="thumb {{ str_starts_with($product->sku, 'FIL') ? 'sun' : 'berry' }}" href="{{ route('product', $product->sku) }}" tabindex="-1" aria-hidden="true"><x-bag :sku="$product->sku" :name="$product->name" /></a>
<div class="line-text"><h2><a href="{{ route('product', $product->sku) }}">{{ $product->name }}</a></h2><p class="soft">{{ $product->price->format() }} each</p>
@if ($line['quantity'] > $available[$product->sku])<p class="error">{{ $available[$product->sku] === 0 ? 'Sold out' : "Only {$available[$product->sku]} left" }}</p>@endif
<div class="line-actions"><form class="line" method="post" action="/cart/{{ $product->sku }}">@csrf @method('PATCH')<input type="number" name="quantity" value="{{ $line['quantity'] }}" min="0" max="99" aria-label="Bags of {{ $product->name }}" required data-stepper data-submit><button class="quiet">Update</button></form>
<form method="post" action="/cart/{{ $product->sku }}">@csrf @method('PATCH')<input type="hidden" name="quantity" value="0"><button class="quiet" aria-label="Remove {{ $product->name }}">Remove</button></form></div></div>
<p class="line-total">{{ $line['total']->format() }}</p></li>
@endforeach
</ul>
<section class="summary"><h2>Summary</h2><table><tbody><tr><td>Items, without shipping</td><td class="num">{{ $itemsTotal->format() }}</td></tr></tbody></table>
<a class="pill wide" href="{{ route('checkout') }}">Go to checkout</a><p class="soft">Shipping is added in the next step.</p></section></div>
@endif
</x-shop>
