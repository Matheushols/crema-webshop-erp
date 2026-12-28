<?php

declare(strict_types=1);

namespace Crema\Ordering\Http;

use App\Support\Money;
use Crema\Catalog\Contracts\ProductInfo;
use Crema\Catalog\Contracts\Products;
use Illuminate\Contracts\Session\Session;

final readonly class Cart
{
    private const string KEY = 'cart';

    private const int MOST = 99;

    public function __construct(private Session $session, private Products $products) {}

    /** @return array<string, int> by SKU */
    public function quantities(): array
    {
        $cart = $this->session->get(self::KEY, []);
        $quantities = [];
        foreach (is_array($cart) ? $cart : [] as $sku => $quantity) {
            if (is_string($sku) && is_int($quantity) && $quantity > 0) {
                $quantities[$sku] = $quantity;
            }
        }

        return $quantities;
    }

    public function add(string $sku, int $quantity): void
    {
        $this->set($sku, ($this->quantities()[$sku] ?? 0) + $quantity);
    }

    public function set(string $sku, int $quantity): void
    {
        $cart = $this->quantities();
        $cart[$sku] = min($quantity, self::MOST);
        $this->session->put(self::KEY, array_filter($cart));
    }

    public function clear(): void
    {
        $this->session->forget(self::KEY);
    }

    /** @return list<array{product: ProductInfo, quantity: int, total: Money}> */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->quantities() as $sku => $quantity) {
            if (($product = $this->products->find($sku)) !== null) {
                $lines[] = ['product' => $product, 'quantity' => $quantity, 'total' => $product->price->times($quantity)];
            }
        }

        return $lines;
    }

    public function total(): Money
    {
        return array_reduce($this->lines(), static fn (Money $sum, array $line): Money => $sum->plus($line['total']), Money::zero());
    }
}
