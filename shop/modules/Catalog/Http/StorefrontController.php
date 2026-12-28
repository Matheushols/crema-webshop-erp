<?php

declare(strict_types=1);

namespace Crema\Catalog\Http;

use Crema\Catalog\Contracts\Availability;
use Crema\Catalog\Contracts\ProductInfo;
use Crema\Catalog\Contracts\Products;
use Illuminate\Contracts\View\View;

final readonly class StorefrontController
{
    public function __construct(private Products $products, private Availability $availability) {}

    public function index(): View
    {
        $products = $this->products->all();

        return view('catalog::index', [
            'products' => $products,
            'available' => $this->availability->of(array_keys($products)),
        ]);
    }

    public function show(string $sku): View
    {
        $product = $this->products->find($sku) ?? abort(404);

        return view('catalog::show', [
            'product' => $product,
            'available' => $this->availability->of([$sku])[$sku],
            'others' => array_filter($this->products->all(), static fn (ProductInfo $other): bool => $other->sku !== $sku),
        ]);
    }
}
