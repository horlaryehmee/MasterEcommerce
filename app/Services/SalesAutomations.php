<?php

namespace App\Services;

use App\Mail\CheckoutReminder;
use App\Mail\PaymentReminder;
use App\Mail\ReviewRequest;
use App\Models\AbandonedCheckout;
use App\Models\BusinessSetting;
use App\Models\Coupon;
use App\Models\EmailOptOut;
use App\Models\Order;
use App\Models\Review;
use App\Support\Automations;
use App\Support\Currency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The sales automations (Admin → Automations), each off until switched on:
 * review requests, abandoned-checkout reminders and unpaid-order reminders.
 *
 * The scheduled run (automations:sales, every 10 minutes) sends what's due.
 * Every email is sent at most once per step, and never to customers who opted out.
 */
class SalesAutomations
{
    /** Session key holding this browser's abandoned-checkout token. */
    public const SESSION_KEY = 'abandoned_checkout';

    /** Online-payment orders get one reminder this long after they were placed. */
    public const PAYMENT_REMINDER_MINUTES = 60;

    /** Orders completed longer ago than this are never asked for a review. */
    public const REVIEW_WITHIN_DAYS = 30;

    /** At most this many emails per step per run, so a backlog never floods the mail server. */
    protected const BATCH = 50;

    /** The visitor's cart (resolved on use: the scheduled run has no session). */
    protected function cart(): Cart
    {
        return app(Cart::class);
    }

    /* ------------------------------------------------------------------ */
    /* Abandoned checkouts                                                 */
    /* ------------------------------------------------------------------ */

    /**
     * Remember the checkout as the customer types (once there's a phone number or
     * email to reach them on). Called from the checkout page; does nothing when
     * cart recovery is off or the cart is empty.
     */
    public function capture(Request $request, array $details): void
    {
        if (! BusinessSetting::current()->cart_recovery_enabled || $this->cart()->lines()->isEmpty()) {
            return;
        }
        if (blank($details['customer_phone'] ?? null) && blank($details['customer_email'] ?? null)) {
            return;
        }

        $values = [
            'customer_name' => $details['customer_name'] ?? null,
            'customer_phone' => $details['customer_phone'] ?? null,
            'customer_email' => isset($details['customer_email']) ? mb_strtolower($details['customer_email']) : null,
            'cart' => $this->cart()->raw(),
            'items' => $this->snapshot(),
            'subtotal' => $this->cart()->total(),
            'currency' => Currency::active(),
            'coupon_code' => $this->cart()->couponCode(),
            'active_at' => now(),
        ];

        $existing = ($token = $request->session()->get(self::SESSION_KEY))
            ? AbandonedCheckout::query()->open()->where('token', $token)->first()
            : null;

        if ($existing) {
            // Changed contact details: reminders start over for the new address.
            if ($existing->customer_email !== $values['customer_email']) {
                $values += ['reminders_sent' => 0, 'last_reminded_at' => null];
            }
            $existing->update($values);

            return;
        }

        $checkout = AbandonedCheckout::query()->create($values);
        $request->session()->put(self::SESSION_KEY, $checkout->token);
    }

    /** The order was placed: the checkout this browser started counts as recovered. */
    public function recovered(Request $request, Order $order): void
    {
        $token = $request->session()->pull(self::SESSION_KEY);
        $email = filled($order->customer_email) ? mb_strtolower($order->customer_email) : null;
        if (! $token && ! $email) {
            return;
        }

        AbandonedCheckout::query()->open()
            ->where(fn ($q) => $q
                ->when($token, fn ($q) => $q->orWhere('token', $token))
                // The same customer finishing in another browser (e.g. from the reminder on their phone).
                ->when($email, fn ($q) => $q->orWhere('customer_email', $email)))
            ->update(['status' => 'recovered', 'order_id' => $order->id, 'recovered_at' => now()]);
    }

    /**
     * Recovery link: put the saved lines back in the cart (keeping what's still on
     * sale), re-apply the coupon, and remember the details for the checkout form.
     */
    public function restore(Request $request, AbandonedCheckout $checkout, ?string $coupon = null): void
    {
        $this->cart()->clear();
        foreach ($checkout->cart as $key => $quantity) {
            $this->cart()->setLine((string) $key, (int) $quantity);
        }
        $this->cart()->lines(); // drops products no longer for sale

        $code = $coupon ?: $checkout->coupon_code;
        if ($code && ($found = Coupon::query()->where('code', $code)->first())) {
            try {
                $this->cart()->applyCoupon($found);
            } catch (Throwable) {
                // No longer valid: the checkout shows prices without it.
            }
        }

        $request->session()->put(self::SESSION_KEY, $checkout->token);
        $request->session()->put('checkout_prefill', array_filter([
            'customer_name' => $checkout->customer_name,
            'customer_phone' => $checkout->customer_phone,
            'customer_email' => $checkout->customer_email,
        ]));
    }

    /** What the admin list and the reminder email show for each line. */
    protected function snapshot(): array
    {
        return $this->cart()->lines()->map(fn (array $l) => [
            'name' => $l['product']->name,
            'variant' => $l['variant']?->label(),
            'quantity' => $l['quantity'],
            'line_total' => \App\Support\Money::format($l['line_total']),
            'url' => $l['product']->url(),
            'image_path' => ($l['variant']?->image ?? $l['product']->primaryImage)?->path,
        ])->values()->all();
    }

    /* ------------------------------------------------------------------ */
    /* Scheduled run                                                       */
    /* ------------------------------------------------------------------ */

    /** @return array{reviews: int, checkouts: int, payments: int} emails sent per automation */
    public function run(): array
    {
        $s = BusinessSetting::current();

        return [
            'reviews' => $s->review_requests_enabled && $s->reviews_enabled ? $this->reviewRequests($s) : 0,
            'checkouts' => $s->cart_recovery_enabled ? $this->checkoutReminders($s) : 0,
            'payments' => $s->payment_reminders_enabled ? $this->paymentReminders() : 0,
        ];
    }

    protected function reviewRequests(BusinessSetting $s): int
    {
        $days = max(1, min(30, (int) $s->review_request_days));
        $orders = Order::query()
            ->where('status', 'completed')
            ->whereNotNull('customer_email')->where('customer_email', '!=', '')
            ->whereNull('review_requested_at')
            ->whereBetween('completed_at', [now()->subDays(self::REVIEW_WITHIN_DAYS), now()->subDays($days)])
            ->with('items')
            ->limit(self::BATCH)->get();

        $sent = 0;
        foreach ($orders as $order) {
            // Claim it first, so an overlapping run can never send it twice.
            if (! Order::query()->whereKey($order->id)->whereNull('review_requested_at')->update(['review_requested_at' => now()])) {
                continue;
            }
            $products = $this->productsToReview($order);
            if ($products === [] || EmailOptOut::has($order->customer_email)) {
                continue;
            }
            $sent += (int) $this->send('reviews.request', $order->customer_email, new ReviewRequest($order, $products), "Order #{$order->number}");
        }

        return $sent;
    }

    /** Products in the order still on the site that this customer hasn't reviewed yet. */
    public function productsToReview(Order $order): array
    {
        $reviewed = Review::query()->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $order->customer_email)])->pluck('product_id')->all();

        return $order->items
            ->filter(fn ($item) => $item->product_id && ! in_array($item->product_id, $reviewed, true))
            ->unique('product_id')
            ->map(fn ($item) => $item->product()->visible()->first())
            ->filter()->values()->all();
    }

    protected function checkoutReminders(BusinessSetting $s): int
    {
        $coupon = $s->cart_recovery_coupon_id ? Coupon::query()->find($s->cart_recovery_coupon_id) : null;
        $coupon = $coupon?->status() === 'active' ? $coupon : null;

        $due = AbandonedCheckout::query()->abandoned()
            ->whereNotNull('customer_email')
            ->where('active_at', '>=', now()->subDays(AbandonedCheckout::REMIND_WITHIN_DAYS))
            ->where(fn ($q) => $q->where('reminders_sent', 0)->orWhere(fn ($q) => $q
                ->where('reminders_sent', 1)->where('last_reminded_at', '<=', now()->subHours(AbandonedCheckout::SECOND_REMINDER_HOURS))))
            ->limit(self::BATCH)->get();

        $sent = 0;
        foreach ($due as $checkout) {
            $step = $checkout->reminders_sent + 1;
            $claimed = AbandonedCheckout::query()->whereKey($checkout->id)->open()->where('reminders_sent', $checkout->reminders_sent)
                ->update(['reminders_sent' => $step, 'last_reminded_at' => now()]);
            if (! $claimed || EmailOptOut::has($checkout->customer_email) || $this->orderedSince($checkout)) {
                continue;
            }
            // The code goes in the last reminder only: the first one is a friendly nudge.
            $sent += (int) $this->send('checkouts.remind', $checkout->customer_email, new CheckoutReminder($checkout, $step, $step === 2 ? $coupon : null), 'Reminder '.$step);
        }

        return $sent;
    }

    /** Ordered anyway (e.g. by phone or from another device): no reminder, and it counts as recovered. */
    protected function orderedSince(AbandonedCheckout $checkout): bool
    {
        $order = Order::query()->whereRaw('LOWER(customer_email) = ?', [$checkout->customer_email])
            ->where('created_at', '>=', $checkout->created_at)->latest('id')->first();
        if ($order) {
            $checkout->update(['status' => 'recovered', 'order_id' => $order->id, 'recovered_at' => now()]);
        }

        return $order !== null;
    }

    protected function paymentReminders(): int
    {
        $orders = Order::query()
            ->where('status', 'awaiting_payment')
            ->whereNotNull('customer_email')->where('customer_email', '!=', '')
            ->whereNull('payment_reminded_at')
            // Old enough to have given up, young enough to still be payable (unpaid orders are cancelled at 24 hours).
            ->whereBetween('created_at', [now()->subHours(Order::UNPAID_CANCEL_HOURS - 2), now()->subMinutes(self::PAYMENT_REMINDER_MINUTES)])
            ->with('items')
            ->limit(self::BATCH)->get();

        $sent = 0;
        foreach ($orders as $order) {
            if (! Order::query()->whereKey($order->id)->whereNull('payment_reminded_at')->update(['payment_reminded_at' => now()])) {
                continue;
            }
            $sent += (int) $this->send('payments.remind', $order->customer_email, new PaymentReminder($order), "Order #{$order->number}");
        }

        return $sent;
    }

    protected function send(string $automation, string $to, \Illuminate\Contracts\Mail\Mailable $mail, string $note): bool
    {
        try {
            Mail::to($to)->send($mail);
            Automations::record($automation, true, $note);

            return true;
        } catch (Throwable $e) {
            Log::warning('Automation email failed', ['automation' => $automation, 'error' => $e->getMessage()]);
            Automations::record($automation, false, $note.': '.$e->getMessage());

            return false;
        }
    }

    /** Daily: forget old abandoned checkouts (customer details aren't kept longer than needed). */
    public function prune(): int
    {
        return AbandonedCheckout::query()->where('created_at', '<', now()->subDays(AbandonedCheckout::PRUNE_DAYS))->delete();
    }
}
