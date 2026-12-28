<?php

declare(strict_types=1);

namespace Crema\Payments\Http;

use Crema\Ordering\Contracts\CurrentCustomer;
use Crema\Ordering\Contracts\OrderStatus;
use Crema\Payments\DeliverPaymentEvent;
use Illuminate\Http\RedirectResponse;

/** Stands in for the provider's payment page. */
final readonly class PayController
{
    public function __construct(private CurrentCustomer $customer) {}

    public function __invoke(string $number): RedirectResponse
    {
        $order = $this->customer->order($number) ?? abort(404);

        if ($order->status !== OrderStatus::Reserved) {
            return redirect()->route('order', $number);
        }
        DeliverPaymentEvent::dispatch($order->number, $order->total()->amount);

        return redirect()->route('order', $number)->with('done', 'Payment sent. This page updates when it is confirmed.');
    }
}
