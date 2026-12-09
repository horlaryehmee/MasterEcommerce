<?php

namespace App\Http\Controllers\Storefront;

use App\Exceptions\CouponException;
use App\Models\BusinessSetting;
use App\Models\Coupon;
use App\Models\Order;
use App\Services\Cart;
use App\Services\Coupons;
use App\Services\OrderMailer;
use App\Services\Shipping;
use App\Services\Stats\Collector;
use App\Support\Seo;
use App\Support\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class CheckoutController extends StorefrontController
{
    public function __construct(protected Cart $cart, protected Shipping $shipping, protected OrderMailer $mailer) {}

    public function show(): Response|RedirectResponse
    {
        if ($this->cart->lines()->isEmpty()) {
            return redirect()->route('cart.show');
        }

        $s = BusinessSetting::current();
        $countries = $this->shipping->allowedCountries($s);
        $default = $this->shipping->defaultCountry($s);

        $coupon = $this->cart->coupon();
        $digitalOnly = ! $this->cart->requiresShipping();

        return $this->page('Storefront/Checkout', [
            // Only downloads: no address or delivery step; an email is needed to receive them.
            'digitalOnly' => $digitalOnly,
            'hasDigital' => $this->cart->hasDigital(),
            'items' => $this->cart->toArray(),
            'subtotal' => $this->cart->subtotal(),
            'discount' => $this->cart->discount(),
            'coupon' => $coupon ? Cart::couponArray($coupon, $s) : null,
            'couponsEnabled' => $coupon !== null || Coupons::enabled(),
            'couponNotice' => $this->cart->takeCouponNotice(),
            'countries' => collect($countries)->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values(),
            // Dropdown states for the allowed countries that have them.
            'states' => collect($countries)->keys()->mapWithKeys(fn ($c) => [$c => Shipping::states($c)])->filter()->all(),
            'defaultCountry' => $default,
            'shippingConfigured' => ! $digitalOnly && $this->shipping->isConfigured(),
            'initialRates' => $digitalOnly ? [] : $this->publicRates($this->ratesFor($default, null, null)),
            'paymentMethods' => collect($this->paymentMethods($s, $digitalOnly))->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
            'money' => \App\Support\Currency::format(),
            // Paying in the second currency: say so, and offer the store currency (more ways to pay).
            'currencyNote' => \App\Support\Currency::isForeign() ? [
                'code' => \App\Support\Currency::active(),
                'base' => \App\Support\Currency::base($s),
                'baseOptions' => array_values($s->paymentMethods(\App\Support\Currency::base($s))),
            ] : null,
            // Opened from a cart reminder: the customer's details, filled in.
            'prefill' => session()->pull('checkout_prefill'),
            // Abandoned-checkout recovery is on: the page saves details as they're typed (and says so).
            'saveDraft' => (bool) $s->cart_recovery_enabled,
            'track' => [Tracking::beginCheckout($this->cart->lines(), $this->cart->total(), $coupon['coupon']->code ?? null)],
        ], Seo::make()->title('Checkout')->noindex());
    }

    /** Live shipping options for the address typed so far (JSON for the checkout page). */
    public function rates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'state' => ['nullable', 'string', 'max:20'],
            'postcode' => ['nullable', 'string', 'max:20'],
        ]);

        return response()->json([
            'rates' => $this->publicRates($this->ratesFor(strtoupper($data['country']), $data['state'] ?? null, $data['postcode'] ?? null)),
        ]);
    }

    public function store(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $s = BusinessSetting::current();
        $lines = $this->cart->lines();

        if ($lines->isEmpty()) {
            return redirect()->route('cart.show')->with('error', 'Your cart is empty — the items may no longer be available.');
        }

        // Only downloads: nothing to ship, so no address, delivery option or "pay on delivery".
        $digitalOnly = ! $this->cart->requiresShipping();
        $hasDigital = $this->cart->hasDigital();
        // Free downloads (or a 100% coupon): no payment step at all.
        $free = $digitalOnly && $this->cart->total() <= 0;
        $methods = $this->paymentMethods($s, $digitalOnly);

        $countries = $this->shipping->allowedCountries($s);
        $states = $digitalOnly ? [] : Shipping::states((string) $request->input('country'));
        $configured = ! $digitalOnly && $this->shipping->isConfigured();

        // Pickup needs no delivery address; find out before validating.
        $rates = ! $digitalOnly && isset($countries[$request->input('country')])
            ? $this->ratesFor($request->input('country'), $request->input('state'), $request->input('postcode'))
            : collect();
        $rate = $rates->firstWhere('id', (int) $request->input('shipping_method'));
        $pickup = $rate && $rate['type'] === 'local_pickup';
        $address = ! $digitalOnly && ! $pickup;

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'max:40', 'regex:/^\+?[0-9()\-\s.]{7,40}$/'],
            // Ticked "same as my phone number" (the default) or a separate WhatsApp number.
            'whatsapp_same' => ['nullable', 'boolean'],
            'customer_whatsapp' => [Rule::requiredIf(! $request->boolean('whatsapp_same', true)), 'nullable', 'string', 'max:40', 'regex:/^\+?[0-9()\-\s.]{7,40}$/'],
            // The payment gateway sends the receipt to this address, and downloads are delivered there too.
            'customer_email' => [Rule::requiredIf($hasDigital || \App\Services\Payments::isOnline($request->input('payment_method'))), 'nullable', 'email:rfc', 'max:160'],
            'country' => $digitalOnly ? ['nullable'] : ['required', Rule::in(array_keys($countries))],
            'state' => $states !== [] ? ['required', Rule::in(array_keys($states))] : ['nullable', 'string', 'max:80'],
            'city' => [Rule::requiredIf($address), 'nullable', 'string', 'max:120'],
            'address' => [Rule::requiredIf($address), 'nullable', 'string', 'max:500'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'shipping_method' => [Rule::requiredIf($configured), 'nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => $free ? ['nullable'] : ['required', Rule::in(array_keys($methods))],
        ], [
            'customer_phone.regex' => 'Enter a valid phone number.',
            'customer_whatsapp.required' => 'Enter your WhatsApp number, or tick “Same as my phone number”.',
            'customer_whatsapp.regex' => 'Enter a valid WhatsApp number.',
            'country.in' => 'We don’t deliver to this country.',
            'state.required' => 'Choose your state.',
            'address.required' => 'Enter your street address.',
            'city.required' => 'Enter your town or city.',
            'shipping_method.required' => 'Choose a delivery option.',
            'payment_method.in' => 'Choose how you would like to pay.',
            'customer_email.required' => $hasDigital
                ? 'Enter your email address. Your download links are sent there.'
                : 'Enter your email address to pay online. Your receipt is sent there.',
        ], [
            'customer_name' => 'name',
            'customer_phone' => 'phone number',
            'customer_email' => 'email',
        ]);

        // The coupon may have stopped applying since the page loaded (expired, used up…).
        // Don't quietly charge the full price: say so and let the customer decide.
        if ($this->cart->couponCode() && ! $this->cart->coupon()) {
            throw ValidationException::withMessages(['coupon' => $this->cart->takeCouponNotice() ?? 'Your coupon can no longer be used.']);
        }

        if ($configured && ! $rate) {
            throw ValidationException::withMessages(['shipping_method' => $rates->isEmpty()
                ? 'Sorry, we don’t deliver to this address yet. Check your country and state, or message us.'
                : 'Choose a delivery option.']);
        }

        $subtotal = $this->cart->subtotal();
        $fee = $rate['cost'] ?? 0.0;
        $couponId = $this->cart->coupon()['coupon']->id ?? null;

        $order = DB::transaction(function () use ($data, $rate, $pickup, $states, $subtotal, $fee, $lines, $s, $couponId, $digitalOnly, $free) {
            // Lock the coupon so two orders can't both take its last use, then check it
            // again with the customer's details (allowed emails, uses per customer).
            $applied = null;
            if ($couponId) {
                $coupon = Coupon::query()->lockForUpdate()->find($couponId);
                try {
                    $applied = $coupon ? app(Coupons::class)->apply($coupon, $lines, [
                        'email' => $data['customer_email'] ?? null,
                        'phone' => $data['customer_phone'],
                    ]) : throw new CouponException('This coupon is not valid.');
                } catch (CouponException $e) {
                    throw ValidationException::withMessages(['coupon' => $e->getMessage()]);
                }
            }
            $discount = $applied['discount'] ?? 0.0;
            $total = round(max(0, $subtotal - $discount) + $fee, 2);
            // Re-checked under the coupon lock: free only if it really costs nothing.
            if ($free && $total > 0) {
                throw ValidationException::withMessages(['payment_method' => 'Choose how you would like to pay.']);
            }
            $method = $free ? 'free' : $data['payment_method'];

            $order = Order::query()->create([
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_whatsapp' => ($data['whatsapp_same'] ?? true) || blank($data['customer_whatsapp'] ?? null) ? $data['customer_phone'] : $data['customer_whatsapp'],
                'customer_email' => $data['customer_email'] ?? null,
                'fulfilment' => $digitalOnly ? 'digital' : ($pickup ? 'pickup' : 'delivery'),
                // Digital: no address. The store's country still lets local phone numbers become WhatsApp links.
                'shipping_country' => $digitalOnly ? $this->shipping->defaultCountry($s) : $data['country'],
                // Stored as the readable name ("Lagos"), so orders read well everywhere.
                'shipping_state' => $digitalOnly ? null : ($states[$data['state'] ?? ''] ?? ($data['state'] ?? null)),
                // For pickup, `address` holds the pickup point the customer chose.
                'address' => $digitalOnly ? null : ($pickup ? $rate['address'] : $data['address']),
                'city' => $digitalOnly || $pickup ? null : $data['city'],
                'postcode' => $digitalOnly ? null : ($data['postcode'] ?? null),
                'shipping_zone_name' => $rate['zone'] ?? null,
                'shipping_method' => $rate['title'] ?? null,
                'shipping_method_type' => $rate['type'] ?? null,
                'notes' => $data['notes'] ?? null,
                'payment_method' => $method,
                // Online payment: not an order to fulfil until the gateway confirms the money.
                // Free downloads are paid (nothing to pay) and complete straight away.
                'status' => match ($method) {
                    'paystack', 'flutterwave' => 'awaiting_payment',
                    'free' => 'completed',
                    default => 'pending',
                },
                'payment_status' => $free ? 'paid' : 'unpaid',
                'paid_at' => $free ? now() : null,
                'subtotal' => $subtotal,
                'coupon_id' => $applied['coupon']->id ?? null,
                'coupon_code' => $applied['coupon']->code ?? null,
                'discount_total' => $discount,
                'delivery_fee' => $fee,
                'total' => $total,
                // The shopper's currency, and its value in the store currency (for reports).
                'currency_code' => \App\Support\Currency::active(),
                'exchange_rate' => \App\Support\Currency::rate(),
            ]);

            $order->items()->createMany($lines->map(fn (array $l) => [
                'product_id' => $l['product']->id,
                'product_variant_id' => $l['variant']?->id,
                'product_name' => $l['product']->name,
                'variant_label' => $l['variant']?->label(),
                'sku' => $l['variant']?->sku,
                'product_slug' => $l['product']->slug,
                'is_digital' => $l['product']->isDigital(),
                'image_path' => ($l['variant']?->image ?? $l['product']->primaryImage)?->path,
                'unit_price' => $l['unit_price'],
                'quantity' => $l['quantity'],
                'line_total' => $l['line_total'],
                'discount' => $applied['lines'][$l['key']] ?? 0,
            ])->all());

            // Free downloads: open them now (paid orders otherwise get theirs when the payment lands).
            app(\App\Services\DigitalDelivery::class)->grant($order);

            return $order;
        });

        $this->cart->clear();
        app(\App\Services\SalesAutomations::class)->recovered($request, $order);
        Collector::linkOrder($request, $order);
        // Let this browser reopen its own orders.
        $request->session()->push('orders', $order->token);
        $this->mailer->placed($order->load('items'));
        // Phone notification to the admin (online payments: once paid, from App\Services\Concerns\SettlesPayments).
        if ($order->status !== 'awaiting_payment') {
            app(\App\Services\AdminAlerts::class)->newOrder($order);
        }

        // Online payment: straight to the gateway's secure page. If it can't start, the
        // order is still saved and its page offers "Pay now".
        if ($gateway = \App\Services\Payments::gateway($order->payment_method)) {
            try {
                // The purchase is tracked (and emails sent) only after the payment succeeds.
                return \Inertia\Inertia::location($gateway->initialize($order, $request->ip()));
            } catch (\RuntimeException $e) {
                return redirect()->route('orders.show', $order->token)->with('error', $e->getMessage());
            }
        }

        // The tokenless thank-you address, so ad pixels record the purchase without seeing the private link.
        return redirect()->route('orders.thanks')->with('analytics', [Tracking::purchase($order)]);
    }

    protected function ratesFor(?string $country, ?string $state, ?string $postcode): Collection
    {
        if (! $country) {
            return collect();
        }

        // Per-item shipping costs count only the items that are shipped.
        return $this->shipping->rates($country, $state, $postcode, $this->cart->total(), $this->cart->physicalCount(), $this->cart->hasFreeShippingCoupon());
    }

    /**
     * Payment options for this cart. Downloads can't be paid "on delivery", so a
     * digital-only cart leaves that out (unless it's the only option the shop has).
     */
    protected function paymentMethods(BusinessSetting $s, bool $digitalOnly): array
    {
        // In the second currency (USD) only online payments that accept it.
        $methods = $s->paymentMethods(\App\Support\Currency::active());
        if ($digitalOnly && count($methods) > 1) {
            unset($methods['delivery']);
        }

        return $methods;
    }

    protected function publicRates(Collection $rates): array
    {
        return $rates->map(fn (array $r) => collect($r)->except('method')->all())->values()->all();
    }
}
