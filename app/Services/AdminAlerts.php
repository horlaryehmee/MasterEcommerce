<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PushSubscription;
use App\Support\AppIcon;
use App\Support\Automations;
use App\Support\Money;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phone/desktop notifications to the admin. Sent after the response (defer),
 * so customers never wait for them, and failures never break checkout.
 */
class AdminAlerts
{
    public function __construct(protected WebPush $push) {}

    /** A real order to fulfil: placed (pay on delivery, transfer…) or paid online. */
    public function newOrder(Order $order): void
    {
        $this->later(fn () => [
            'title' => "New order #{$order->number} · ".$order->money($order->total),
            'body' => $order->customer_name.' · '.$order->itemCount().' '.($order->itemCount() === 1 ? 'item' : 'items').' · '.(Order::PAYMENT_METHODS[$order->payment_method] ?? $order->payment_method).($order->payment_status === 'paid' ? ' (paid)' : ''),
            'url' => route('admin.orders.show', $order, false),
            'tag' => 'order-'.$order->id,
        ]);
    }

    /** The payment gateway reported a payment that doesn't match the order. */
    public function paymentFlagged(Payment $payment): void
    {
        $order = $payment->order;
        $this->later(fn () => [
            'title' => "Check payment for order #{$order->number}",
            'body' => 'The amount or currency '.(\App\Services\Payments::gateway($payment->provider)?->name() ?? 'the payment provider').' reported doesn’t match the order. It was not marked as paid.',
            'url' => route('admin.orders.show', $order, false),
            'tag' => 'payment-'.$payment->id,
        ]);
    }

    /** A customer review is waiting for approval. */
    public function reviewWaiting(\App\Models\Review $review): void
    {
        $this->later(fn () => [
            'title' => 'New '.$review->rating.'★ review to approve',
            'body' => $review->name.' on '.$review->product->name.': “'.\Illuminate\Support\Str::limit($review->body, 80).'”',
            'url' => '/admin/reviews?status=pending',
            'tag' => 'review-'.$review->id,
        ]);
    }

    /** A customer uploaded a bank-transfer receipt to check. */
    public function receiptUploaded(\App\Models\PaymentReceipt $receipt): void
    {
        $order = $receipt->order;
        $this->later(fn () => [
            'title' => "Payment receipt for order #{$order->number}",
            'body' => $order->customer_name.' says they’ve paid '.$order->money($order->total).'. Check your bank, then confirm the payment.',
            'url' => route('admin.orders.show', $order, false),
            'tag' => 'receipt-'.$receipt->id,
        ]);
    }

    /** A bank-transfer customer pressed "I've made the payment". */
    public function paymentReported(Order $order): void
    {
        $hasReceipt = $order->receipts()->exists();
        $this->later(fn () => [
            'title' => "Order #{$order->number}: customer says they’ve paid",
            'body' => $order->customer_name.' sent '.$order->money($order->total).' by bank transfer'.($hasReceipt ? ' (receipt attached)' : '').'. Check your bank, then confirm the payment.',
            'url' => route('admin.orders.show', $order, false),
            'tag' => 'order-'.$order->id.'-paid',
        ]);
    }

    public function test(PushSubscription $subscription): bool
    {
        return $this->push->send([$subscription], $this->payload([
            'title' => 'Notifications are on',
            'body' => 'You’ll get an alert like this for every new order.',
            'url' => '/admin/orders',
            'tag' => 'test',
        ])) === 1;
    }

    protected function later(callable $make): void
    {
        if (! PushSubscription::query()->active()->exists()) {
            return;
        }
        defer(function () use ($make) {
            try {
                $payload = $this->payload($make());
                $this->push->notify($payload);
                Automations::record('push', true, $payload['title']);
            } catch (Throwable $e) {
                Log::warning('Admin notification failed', ['error' => $e->getMessage()]);
                Automations::record('push', false, $e->getMessage());
            }
        });
    }

    /** Adds the admin app icon and the number for the app-icon badge (new orders waiting). */
    protected function payload(array $data): array
    {
        return $data + [
            'icon' => AppIcon::url('admin', 192) ?? route('pwa.icon', ['app' => 'admin']),
            'badge' => Order::query()->where('status', 'pending')->count(),
        ];
    }
}
