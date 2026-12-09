<?php

namespace App\Http\Controllers\Storefront;

use App\Models\AbandonedCheckout;
use App\Models\BusinessSetting;
use App\Models\EmailOptOut;
use App\Models\Order;
use App\Models\Product;
use App\Services\SalesAutomations;
use App\Support\Seo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Links and calls behind the sales automations: saving the checkout as it's
 * typed, the "complete my order" link, the review stars, and unsubscribing.
 */
class AutomationLinkController extends StorefrontController
{
    public function __construct(protected SalesAutomations $automations) {}

    /** Checkout page, as the customer types (debounced): remember it in case they leave. */
    public function draft(Request $request): JsonResponse
    {
        $request->merge(['customer_email' => trim((string) $request->input('customer_email')) ?: null]);
        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9()\-\s.]{7,40}$/'],
            'customer_email' => ['nullable', 'email:rfc', 'max:160'],
        ]);
        $this->automations->capture($request, $data);

        return response()->json(['ok' => true]);
    }

    /** "Complete my order" from a reminder: refill the cart and open the checkout. */
    public function recover(Request $request, string $token): RedirectResponse
    {
        $checkout = AbandonedCheckout::query()->where('token', $token)->first();
        if (! $checkout || $checkout->status === 'recovered') {
            return redirect()->route('home')->with('success', $checkout ? 'You’ve already completed this order — thank you!' : 'That link has expired. Your cart may still be waiting.');
        }

        $this->automations->restore($request, $checkout, $request->query('coupon'));

        return redirect()->route(app(\App\Services\Cart::class)->lines()->isEmpty() ? 'cart.show' : 'checkout.show');
    }

    /** A star in the review-request email: the product's review form, filled in. */
    public function review(Request $request, string $token, Product $product, int $rating): RedirectResponse
    {
        $order = Order::query()->where('token', $token)->firstOrFail();
        abort_unless(BusinessSetting::current()->reviews_enabled && $order->items()->where('product_id', $product->id)->exists(), 404);

        $request->session()->put('review_prefill', [
            'product_id' => $product->id,
            'rating' => max(1, min(5, $rating)),
            'name' => \Illuminate\Support\Str::limit((string) $order->customer_name, 60, ''),
            'email' => $order->customer_email,
        ]);

        return redirect()->to($product->url().'#reviews');
    }

    /** Footer link in review and reminder emails. A page with a button: mail scanners that open links don't unsubscribe anyone. */
    public function unsubscribe(Request $request, string $email): Response
    {
        return $this->page('Storefront/Unsubscribe', [
            'email' => $email,
            'done' => EmailOptOut::has($email),
            'action' => $request->fullUrl(),
        ], Seo::make()->title('Email preferences')->noindex());
    }

    public function confirmUnsubscribe(string $email): RedirectResponse
    {
        EmailOptOut::add($email);
        // Nothing more is on its way for unfinished checkouts.
        AbandonedCheckout::query()->open()->where('customer_email', mb_strtolower($email))->update(['reminders_sent' => 2]);

        return back();
    }
}
