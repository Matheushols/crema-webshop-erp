<?php

declare(strict_types=1);

namespace Crema\Ordering\Http;

use Crema\Catalog\Contracts\Availability;
use Crema\Catalog\Contracts\Products;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class CartController
{
    public function __construct(private Cart $cart, private Products $products, private Availability $availability) {}

    public function show(): View
    {
        return view('ordering::cart', [
            'lines' => $this->cart->lines(),
            'available' => $this->availability->of(array_keys($this->cart->quantities())),
            'itemsTotal' => $this->cart->total(),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $request->validate(['sku' => ['required', 'string'], 'quantity' => ['required', 'integer', 'between:1,99']]);
        $product = $this->products->find($request->string('sku')->toString()) ?? abort(404);
        $this->cart->add($product->sku, $request->integer('quantity'));

        return redirect()->route('cart')->with('done', "{$product->name} is in your cart.");
    }

    public function update(Request $request, string $sku): RedirectResponse
    {
        $request->validate(['quantity' => ['required', 'integer', 'between:0,99']]);
        $this->cart->set($sku, $request->integer('quantity'));

        return redirect()->route('cart');
    }
}
