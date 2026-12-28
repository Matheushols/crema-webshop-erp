<x-shop title="Checkout">
<h1>Checkout</h1>
<div class="columns">
<form class="stack" method="post" action="{{ route('checkout') }}" data-once>@csrf
<h2>Who is it for?</h2>
<x-field name="name" label="Full name" autocomplete="name" maxlength="120" />
<x-field name="email" label="Email" type="email" autocomplete="email" maxlength="190" />
<h2>Where should it go?</h2>
<label>Country<select name="country" autocomplete="country" required data-postcode-hint="postcode-hint" @error('country') aria-invalid="true" aria-describedby="country-error" @enderror>
@foreach ($countries as $country)<option value="{{ $country->value }}" data-example="{{ $country->postcodeExample() }}" @selected(old('country') === $country->value)>{{ $country->label() }}</option>@endforeach</select>
@error('country')<span class="error" id="country-error">{{ $message }}</span>@enderror</label>
<div class="pair wide-first"><x-field name="street" label="Street" autocomplete="address-line1" maxlength="120" /><x-field name="house_number" label="House number" maxlength="10" /></div>
<x-field name="box" label="Box, apartment or floor" optional autocomplete="address-line2" maxlength="10" />
<div class="pair wide-last"><x-field name="postcode" label="Postcode" autocomplete="postal-code" maxlength="20" hint="Example: 1000" /><x-field name="city" label="City" autocomplete="address-level2" maxlength="80" /></div>
<div><button>Reserve and continue to payment</button></div>
<p class="soft">We hold your coffee for 15 minutes while you pay. This is a demonstration: use invented details.</p></form>
<section class="summary"><h2>Your order</h2><ul class="mini">
@foreach ($lines as $line)<li><span class="thumb {{ str_starts_with($line['product']->sku, 'FIL') ? 'sun' : 'berry' }}" aria-hidden="true"><x-bag :sku="$line['product']->sku" :name="$line['product']->name" /></span><span>{{ $line['quantity'] }} × {{ $line['product']->name }}</span><span>{{ $line['total']->format() }}</span></li>@endforeach</ul>
<table><tbody><tr><td>Shipping</td><td class="num">{{ $shipping->format() }}</td></tr></tbody><tfoot><tr><td>Total</td><td class="num">{{ $total->format() }}</td></tr></tfoot></table></section>
</div>
</x-shop>
