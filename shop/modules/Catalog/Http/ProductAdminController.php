<?php

declare(strict_types=1);

namespace Crema\Catalog\Http;

use App\Support\Money;
use Crema\Catalog\Contracts\Availability;
use Crema\Catalog\Contracts\Products;
use Crema\Catalog\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class ProductAdminController
{
    public function __construct(private Products $products, private Availability $availability) {}

    public function index(): View
    {
        $products = $this->products->all();

        return view('catalog::admin', [
            'products' => $products,
            'available' => $this->availability->of(array_keys($products)),
        ]);
    }

    /** BR04: orders already placed keep the price they were placed at. */
    public function update(Request $request, string $sku): RedirectResponse
    {
        $request->validate(['price' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999']]);
        $product = Product::query()->findOrFail($sku);
        $product->price = Money::of($request->string('price')->toString())->amount;
        $product->save();

        return back()->with('done', "New price for {$product->name}. Existing orders keep the old one.");
    }
}
