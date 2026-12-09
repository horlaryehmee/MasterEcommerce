<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Flutterwave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Customer-facing Flutterwave routes. As with Paystack, none of them trusts what
 * the browser or the webhook body says about the payment: each one asks
 * Flutterwave's API (see App\Services\Flutterwave::verify) before anything is
 * marked paid.
 */
class FlutterwaveController extends Controller
{
    public function __construct(protected Flutterwave $flutterwave) {}

    /** Flutterwave sends the customer back here: ?status=…&tx_ref=…&transaction_id=… */
    public function callback(Request $request): RedirectResponse
    {
        $reference = (string) $request->query('tx_ref', '');
        $payment = preg_match(PaystackController::REFERENCE, $reference)
            ? Payment::query()->where('reference', $reference)->where('provider', 'flutterwave')->with('order')->first()
            : null;
        abort_unless($payment && $payment->order, 404);

        $order = $payment->order;
        $payment = $this->flutterwave->verify($payment, $request->query('transaction_id'));
        if ($payment === null) {
            return redirect()->route('orders.show', $order->token)->with('error', 'Payment confirmation is temporarily unavailable. Please check this order again shortly.');
        }
        // The customer closed or cancelled Flutterwave's page. A transfer still waiting is
        // treated as not paid (one that does arrive later is still recorded through the webhook).
        if ($request->query('status') === 'cancelled' && $payment->status === 'pending') {
            Payment::query()->whereKey($payment->id)->where('status', 'pending')
                ->update(['status' => 'abandoned', 'message' => 'Cancelled by the customer on Flutterwave.']);
            $payment->refresh();
        }
        $order->refresh();
        $to = redirect()->route('orders.show', $order->token);

        // Paid in this browser (just placed here): the tokenless thank-you address, where pixels can record the purchase.
        $ownBrowser = collect((array) $request->session()->get('orders', []))->last() === $order->token;

        return match ($payment->status) {
            'success' => ($ownBrowser ? redirect()->route('orders.thanks') : $to)->with('success', 'Payment received. Thank you!')->with('analytics', [\App\Support\Tracking::purchase($order)]),
            'pending' => $to,
            'flagged' => $to->with('error', 'We received a payment that doesn’t match this order. We’ll check it and contact you.'),
            'abandoned' => $to->with('error', 'Payment cancelled. You haven’t been charged.'),
            default => $to->with('error', 'Your payment didn’t go through. You haven’t been charged.'),
        };
    }

    /**
     * Flutterwave → server notification. Carries the secret hash set in the
     * Flutterwave dashboard in the verif-hash header; anything else is rejected.
     */
    public function webhook(Request $request): Response
    {
        $payload = $request->getContent();
        if (strlen($payload) > 100_000 || ! $this->flutterwave->validWebhookHash($request->header('verif-hash'))) {
            Log::notice('Flutterwave webhook rejected: bad secret hash', ['ip' => $request->ip()]);

            return response('Invalid signature', 401);
        }

        $event = json_decode($payload, true);
        $reference = (string) data_get($event, 'data.tx_ref', '');

        if (data_get($event, 'event') === 'charge.completed' && preg_match(PaystackController::REFERENCE, $reference)) {
            $payment = Payment::query()->where('reference', $reference)->where('provider', 'flutterwave')->first();
            // Don't take the webhook's word for it either: verify with the API.
            if ($payment && $this->flutterwave->verify($payment, data_get($event, 'data.id')) === null) {
                return response('Verification unavailable', 503);
            }
        }

        return response('OK', 200);
    }
}
