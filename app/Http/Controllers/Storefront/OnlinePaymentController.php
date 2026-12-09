<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** "Pay now" on the order page: a new, server-verified attempt with the order's gateway. */
class OnlinePaymentController extends Controller
{
    public function pay(Request $request, string $token): SymfonyResponse
    {
        $order = Order::query()->where('token', $token)->firstOrFail();
        $gateway = Payments::gateway($order->payment_method);
        if (! $gateway || ! $order->awaitsOnlinePayment() || ! $gateway->ready(null, $order->currency())) {
            return redirect()->route('orders.show', $token);
        }

        try {
            return Inertia::location($gateway->initialize($order, $request->ip()));
        } catch (RuntimeException $e) {
            return redirect()->route('orders.show', $token)->with('error', $e->getMessage());
        }
    }
}
