<?php

declare(strict_types=1);

namespace Crema\Ordering;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Crema\Ordering\Contracts\Address;
use Crema\Ordering\Contracts\Country;
use Crema\Ordering\Contracts\OrderLineSummary;
use Crema\Ordering\Contracts\OrderStatus;
use Crema\Ordering\Contracts\OrderSummary;
use Crema\Ordering\Contracts\PaymentConfirmation;
use Crema\Ordering\Contracts\PaymentEffect;
use Crema\Ordering\Contracts\PaymentRefused;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property string $number
 * @property string $customer_id
 * @property OrderStatus $status
 * @property string|int|float $items_total
 * @property string|int|float $shipping_total
 * @property CarbonImmutable $reserved_until
 * @property CarbonImmutable|null $paid_at
 * @property string|null $erp_sales_order
 * @property CarbonImmutable $updated_at
 * @property string $customer_name
 * @property string|null $shipping_address free text, only in the first orders
 * @property string|null $shipping_street
 * @property string|null $shipping_house_number
 * @property string|null $shipping_box
 * @property string|null $shipping_postcode
 * @property string|null $shipping_city
 * @property Country|null $shipping_country
 * @property Collection<int, OrderLine> $lines
 */
final class Order extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'number';

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'shipping_country' => Country::class, 'reserved_until' => 'datetime', 'paid_at' => 'datetime'];
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class, 'order_number', 'number')->orderBy('sku');
    }

    public function total(): Money
    {
        return Money::fromDatabase($this->items_total)->plus(Money::fromDatabase($this->shipping_total));
    }

    public function markPaid(PaymentConfirmation $payment): PaymentEffect
    {
        if (! $payment->amount->equals($this->total())) {
            throw new PaymentRefused("Order {$this->number} costs {$this->total()->amount}, the payment is {$payment->amount->amount}.");
        }

        // The clock decides, not whether the expiry job has already run.
        if ($this->status === OrderStatus::Reserved && $this->reserved_until->lessThan($payment->receivedAt)) {
            $this->moveTo(OrderStatus::Expired);
        }
        if ($this->status === OrderStatus::Expired) {
            return PaymentEffect::ArrivedAfterExpiry;
        }
        if ($this->status !== OrderStatus::Reserved) {
            return PaymentEffect::OrderAlreadyPaid;
        }

        $this->moveTo(OrderStatus::Paid);
        $this->paid_at = CarbonImmutable::instance($payment->receivedAt);

        return PaymentEffect::OrderPaid;
    }

    public function markSentToErp(string $erpSalesOrder): void
    {
        if ($this->status === OrderStatus::Paid) {
            $this->moveTo(OrderStatus::SentToErp);
        }
        $this->erp_sales_order = $erpSalesOrder;
    }

    public function moveTo(OrderStatus $next): void
    {
        if (! $this->status->canBecome($next)) {
            throw new LogicException("Order {$this->number} cannot go from {$this->status->value} to {$next->value}.");
        }
        $this->status = $next;
    }

    /** @return list<string> what goes on the parcel. Personal data, so it is not part of the summary. */
    public function parcelLabel(): array
    {
        $address = $this->shipping_country === null
            ? [(string) $this->shipping_address]
            : (new Address(
                (string) $this->shipping_street, (string) $this->shipping_house_number, $this->shipping_box,
                (string) $this->shipping_postcode, (string) $this->shipping_city, $this->shipping_country,
            ))->lines();

        return [$this->customer_name, ...$address];
    }

    public function summary(): OrderSummary
    {
        return new OrderSummary(
            $this->number,
            $this->status,
            Money::fromDatabase($this->items_total),
            Money::fromDatabase($this->shipping_total),
            $this->erp_sales_order,
            $this->paid_at,
            $this->updated_at,
            array_values($this->lines->map(static fn (OrderLine $line): OrderLineSummary => new OrderLineSummary(
                $line->sku, $line->name, $line->quantity, Money::fromDatabase($line->unit_price),
            ))->all()),
        );
    }
}
