<x-control title="Products">
<section class="scroll"><table><thead><tr><th>Product</th><th>SKU</th><th class="num">Available now</th><th>Price in euros</th></tr></thead><tbody>
@foreach ($products as $product)
<tr><td>{{ $product->name }}</td><td>{{ $product->sku }}</td><td class="num">{{ $available[$product->sku] }}</td><td>
@if (auth()->user()->role === \App\Auth\Role::Catalogue)
<form class="line" method="post" action="/control/products/{{ $product->sku }}">@csrf @method('PATCH')<input name="price" value="{{ $product->price->amount }}" inputmode="decimal" aria-label="Price of {{ $product->name }}" required><button>Change price</button></form>@error('price')<span class="error">{{ $message }}</span>@enderror
@else {{ $product->price->amount }} @endif
</td></tr>
@endforeach
</tbody></table></section>
<p class="soft">Stock belongs to the ERP and cannot be edited here.</p>
</x-control>
