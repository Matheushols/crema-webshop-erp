@if ($available > 0)
<form class="line buy" method="post" action="{{ route('cart') }}">@csrf<input type="hidden" name="sku" value="{{ $product->sku }}">
<label><span class="unseen">Bags of {{ $product->name }}</span><input type="number" name="quantity" value="1" min="1" max="{{ min(99, $available) }}" required data-stepper></label><button>Add to cart</button></form>
<p @class(['stock', 'low' => $available <= 10])>{{ $available <= 10 ? "Only {$available} left" : 'In stock' }}</p>
@else
<p class="stock out"><strong>Sold out.</strong> The next roast is on its way.</p>
@endif
