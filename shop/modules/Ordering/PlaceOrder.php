<?php

declare(strict_types=1);

namespace Crema\Ordering;

use App\Support\Money;
use Crema\Catalog\Contracts\Availability;
use Crema\Catalog\Contracts\Products;
use Crema\Ordering\Contracts\Checkout;
use Crema\Ordering\Contracts\CustomerDetails;
use Crema\Ordering\Contracts\OrderStatus;
use Crema\Ordering\Contracts\OrderSummary;
use Crema\Ordering\Contracts\OutOfStock;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use RuntimeException;

final readonly class PlaceOrder implements Checkout
{
    public function __construct(
        private ConnectionInterface $db,
        private Products $products,
        private Availability $availability,
        private Money $shipping,
        private int $reservationMinutes,
    ) {}

    public function place(array $quantities, CustomerDetails $customer): OrderSummary
    {
        if ($quantities === [] || min($quantities) < 1) {
            throw new InvalidArgumentException('An order needs at least one item.');
        }

        return $this->db->transaction(function () use ($quantities, $customer): OrderSummary {
            $available = $this->availability->lockAndGet(array_keys($quantities));
            $lines = [];
            $total = Money::zero();

            foreach ($quantities as $sku => $quantity) {
                $product = $this->products->find($sku) ?? throw new InvalidArgumentException("Unknown product {$sku}.");

                if ($quantity > $available[$sku]) {
                    throw new OutOfStock($sku, $product->name, $available[$sku]);
                }

                $total = $total->plus($product->price->times($quantity));
                $lines[] = [
                    'sku' => $sku, 'name' => $product->name, 'quantity' => $quantity, 'unit_price' => $product->price->amount,
                ];
            }

            $order = Order::query()->create([
                'number' => $this->nextNumber(),
                'customer_id' => $customer->customerId,
                'status' => OrderStatus::Reserved,
                'items_total' => $total->amount,
                'shipping_total' => $this->shipping->amount,
                'reserved_until' => now()->addMinutes($this->reservationMinutes),
                'paid_at' => null,
                'erp_sales_order' => null,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'shipping_street' => $customer->address->street,
                'shipping_house_number' => $customer->address->houseNumber,
                'shipping_box' => $customer->address->box,
                'shipping_postcode' => $customer->address->postcode,
                'shipping_city' => $customer->address->city,
                'shipping_country' => $customer->address->country,
            ]);
            $order->lines()->createMany($lines);

            return $order->load('lines')->summary();
        });
    }

    /** Fixed width, so that numbers also sort as text: the ERP is asked for ranges of them. The fictional shop opened in 2027. */
    private function nextNumber(): string
    {
        $this->db->table('order_numbers')->where('id', 1)->increment('last_number');
        $number = $this->db->table('order_numbers')->where('id', 1)->value('last_number');

        if (! is_numeric($number)) {
            throw new RuntimeException('The order number range is missing. Run the seeder.');
        }

        return sprintf('CR-%d-%06d', max(2027, now()->year), $number);
    }
}
