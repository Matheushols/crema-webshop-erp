@use('Crema\Ordering\Contracts\OrderStatus')
<x-shop :title="'Order '.$order->number">
<div data-order-status="{{ $order->status->value }}" data-status-url="{{ route('order.status', $order->number) }}">
<section class="status"><h1>{{ match ($order->status) {
    OrderStatus::Reserved => 'Your coffee is reserved',
    OrderStatus::Expired => 'This order has expired',
    OrderStatus::Paid => 'Thank you. Your payment arrived',
    OrderStatus::SentToErp => 'We are preparing your coffee',
    OrderStatus::Shipped => 'Your coffee is on its way',
    OrderStatus::Completed => 'Your order is complete',
} }}</h1><p>Order {{ $order->number }}</p>
@if ($order->status === OrderStatus::Expired)
<p>The 15 minutes ran out before the payment arrived, so the coffee went back on the shelf.</p><p><a class="pill light" href="{{ route('shop') }}#coffee">Order again</a></p>
@else
<ol class="steps">@php($reached = array_search($order->status, $steps, true))
@foreach ($steps as $index => $step)<li @class(['done' => $index <= $reached]) @if ($index === $reached) aria-current="step" @endif>{{ $step->label() }}</li>@endforeach</ol>
@endif
</section>
<div @class(['columns' => $order->status === OrderStatus::Reserved])>
@if ($order->status === OrderStatus::Reserved)
<form class="stack" method="post" action="/orders/{{ $order->number }}/pay" data-once>@csrf<h2>Pay to confirm it</h2><p>We hold your bags for 15 minutes. This payment is simulated, so no card is needed.</p><div><button>Pay {{ $order->total()->format() }}</button></div></form>
@endif
<section class="summary"><h2>Items</h2><ul class="mini">
@foreach ($order->lines as $line)<li><span class="thumb {{ str_starts_with($line->sku, 'FIL') ? 'sun' : 'berry' }}" aria-hidden="true"><x-bag :sku="$line->sku" :name="$line->name" /></span><span>{{ $line->quantity }} × {{ $line->name }}</span><span>{{ $line->unitPrice->times($line->quantity)->format() }}</span></li>@endforeach</ul>
<table><tbody><tr><td>Shipping</td><td class="num">{{ $order->shippingTotal->format() }}</td></tr></tbody><tfoot><tr><td>Total</td><td class="num">{{ $order->total()->format() }}</td></tr></tfoot></table>
<h2 class="deliver">Delivery address</h2><address>@foreach ($parcelLabel as $line){{ $line }}<br>@endforeach</address></section>
</div></div>
</x-shop>
