<?php

namespace App\Support;

use App\Models\AbandonedCheckout;
use App\Models\AgentConnection;
use App\Models\Order;
use App\Models\BusinessSetting;
use App\Models\HomepageSetting;
use App\Models\PushSubscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Admin → Automations: everything the website does by itself (emails, phone
 * alerts, scheduled tasks), whether each one is on, and when it last ran.
 *
 * Last runs are kept in the cache (a cache clear only forgets the history).
 */
class Automations
{
    /** Cache key of the scheduler heartbeat (written every minute by the cron job). */
    public const HEARTBEAT = 'automations.heartbeat';

    /** The scheduler counts as running when it checked in within this many minutes. */
    public const HEARTBEAT_MINUTES = 5;

    /** Remember the outcome of one automation run. Never throws: tracking must not break the job. */
    public static function record(string $key, bool $ok, ?string $note = null): void
    {
        try {
            Cache::forever("automations.run.{$key}", ['at' => now()->toIso8601String(), 'ok' => $ok, 'note' => $note ? mb_substr($note, 0, 200) : null]);
        } catch (Throwable) {
        }
    }

    public static function heartbeat(): void
    {
        Cache::forever(self::HEARTBEAT, now()->toIso8601String());
    }

    /** @return array{at: string, ok: bool, note: ?string}|null */
    public static function lastRun(string $key): ?array
    {
        return Cache::get("automations.run.{$key}");
    }

    /** Scheduler state: running (checked in recently), stopped (it ran before) or never seen. */
    public static function scheduler(): array
    {
        $at = Cache::get(self::HEARTBEAT);
        $running = $at && Carbon::parse($at)->gt(now()->subMinutes(self::HEARTBEAT_MINUTES));

        return [
            'state' => $running ? 'running' : ($at ? 'stopped' : 'never'),
            'last' => $at,
            'cron' => '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1',
        ];
    }

    /**
     * Every automation, grouped. status: on | off | problem.
     * A scheduled task that is on but whose scheduler isn't running becomes a problem.
     */
    public static function all(): array
    {
        $s = BusinessSetting::current();
        $home = HomepageSetting::current();
        $mail = MailSettings::status($s);
        $scheduler = self::scheduler();
        $shop = (bool) $s->shop_enabled;
        $online = $shop && ($s->pay_paystack_enabled || $s->pay_flutterwave_enabled);
        $devices = PushSubscription::query()->active()->count();
        $ordersLink = '/admin/settings?tab=shop';
        $mailProblem = $mail['delivers'] ? null : 'Waiting for email to be set up (see the top of this page).';

        $email = function (string $key, string $title, string $when, bool $enabled, ?string $to = null) use ($shop, $mailProblem, $ordersLink) {
            [$status, $note] = match (true) {
                ! $shop => ['off', 'Online ordering is off.'],
                ! $enabled => ['off', 'Switched off.'],
                (bool) $mailProblem => ['problem', $mailProblem],
                default => ['on', $to ? "Sent to {$to}." : null],
            };

            return self::item($key, $title, $when, $status, $note, $status === 'problem' && $mailProblem ? '/admin/settings?tab=email' : $ordersLink);
        };

        $scheduled = function (string $key, string $title, string $when, bool $enabled, string $offNote, string $link) use ($scheduler) {
            [$status, $note] = match (true) {
                ! $enabled => ['off', $offNote],
                $scheduler['state'] !== 'running' => ['problem', 'Waiting for the scheduler (see the top of this page).'],
                default => ['on', null],
            };

            return self::item($key, $title, $when, $status, $note, $link) + ['scheduled' => true];
        };

        $promoEnds = $home->promo_enabled && $home->promo_ends_at;

        return [
            [
                'key' => 'sales',
                'title' => 'Sales boosters',
                'items' => self::sales($s, $shop, $online, $mail['delivers'], $scheduler['state'] === 'running'),
            ],
            [
                'key' => 'emails',
                'title' => 'Order emails',
                'items' => [
                    $email('email.owner_new_order', 'New-order email to you', 'When a customer places an order (online payments: once paid).', (bool) $s->email_owner_new_order, $s->orderNotificationAddress()),
                    $email('email.customer_new_order', 'Order confirmation to the customer', 'When a customer places an order and gave an email address.', (bool) $s->email_customer_new_order),
                    $email('email.customer_update', 'Order update emails to the customer', 'When you mark an order Confirmed, Out for delivery, Completed or Cancelled, or Paid or Refunded.', (bool) $s->email_customer_updates),
                ],
            ],
            [
                'key' => 'alerts',
                'title' => 'Phone & desktop alerts',
                'items' => [
                    self::item(
                        'push',
                        'Instant alerts to your phone or computer',
                        'New orders, receipts and payments to check, and reviews waiting for approval.',
                        $devices > 0 ? 'on' : 'off',
                        $devices > 0 ? 'On for '.$devices.' '.($devices === 1 ? 'device' : 'devices').'.' : 'Not turned on for any device yet.',
                        '/admin/profile',
                    ),
                ],
            ],
            [
                'key' => 'scheduled',
                'title' => 'Scheduled tasks',
                'items' => [
                    $scheduled('orders.cancel_unpaid', 'Cancel unpaid online orders', 'Every hour: online-payment orders still unpaid after '.\App\Models\Order::UNPAID_CANCEL_HOURS.' hours are checked with the payment provider, then cancelled (stock and coupon uses are freed).', $online, 'Only used when Paystack or Flutterwave is on.', $ordersLink),
                    $scheduled('currency.update_rate', 'Update the exchange rate', 'Every 6 hours: fetches the latest USD rate for your second currency.', $s->multi_currency_enabled && $s->currency_rate_mode === 'auto', 'Only used with a second currency on an automatic rate.', '/admin/settings?tab=currency'),
                    $scheduled('stats.prune', 'Tidy visitor statistics', 'Every night: removes visitor statistics older than 25 months. Once a month: refreshes the visitor-location database.', true, '', '/admin/analytics'),
                    $scheduled('agent.sync', 'Check for website updates', 'Every few minutes: asks your update server for new versions and installs the ones it sends.', AgentConnection::current() !== null, 'Not connected to an update server.', '/admin/updates'),
                ],
            ],
            [
                'key' => 'website',
                'title' => 'Website',
                'items' => [
                    self::item(
                        'promo.ends',
                        'Promotional banner ends by itself',
                        'Your homepage offer disappears at the end date you set.',
                        $promoEnds ? ($home->promo_ends_at->isPast() ? 'off' : 'on') : 'off',
                        $promoEnds
                            ? ($home->promo_ends_at->isPast() ? 'The offer has ended.' : 'Ends '.$home->promo_ends_at->clone()->setTimezone($s->timezone ?: config('app.timezone'))->format('j M Y, g:i A').'.')
                            : 'No end date set (or the banner is off).',
                        '/admin/content?tab=promo',
                        false,
                    ),
                ],
            ],
        ];
    }

    /**
     * Review requests, cart recovery and payment reminders: switched on and set
     * up right here, with what each has achieved in the last 30 days.
     */
    protected static function sales(BusinessSetting $s, bool $shop, bool $online, bool $mailOk, bool $schedulerOk): array
    {
        $since = now()->subDays(30);
        $state = function (bool $enabled, ?string $unavailable) use ($mailOk, $schedulerOk): array {
            return match (true) {
                $unavailable !== null => ['off', $unavailable],
                ! $enabled => ['off', null],
                ! $mailOk => ['problem', 'Waiting for email to be set up (see the top of this page).'],
                ! $schedulerOk => ['problem', 'Waiting for the scheduler (see the top of this page).'],
                default => ['on', null],
            };
        };

        // Review requests
        [$status, $note] = $state((bool) $s->review_requests_enabled, match (true) {
            ! $shop => 'Online ordering is off.',
            ! $s->reviews_enabled => 'Customer reviews are off (Admin → Reviews).',
            default => null,
        });
        $asked = Order::query()->where('review_requested_at', '>=', $since)->count();
        // Reviews from customers who were asked (written after the request went out).
        $reviews = \App\Models\Review::query()->where('created_at', '>=', $since)
            ->whereHas('order', fn ($q) => $q->whereNotNull('review_requested_at')->whereColumn('orders.review_requested_at', '<=', 'reviews.created_at'))
            ->count();
        $review = self::item('reviews.request', 'Ask buyers for a review', 'Emails customers '.$s->review_request_days.' '.($s->review_request_days == 1 ? 'day' : 'days').' after you mark their order Completed, with one-tap stars for each product. Their review shows as a verified purchase.', $status, $note, '/admin/reviews') + [
            'setting' => 'review_requests',
            'enabled' => (bool) $s->review_requests_enabled,
            'available' => $shop && $s->reviews_enabled,
            'options' => ['review_request_days' => (int) $s->review_request_days],
            'stats' => $asked || $reviews ? "Last 30 days: {$asked} ".($asked === 1 ? 'request' : 'requests').' sent, '.$reviews.' '.($reviews === 1 ? 'review' : 'reviews').' received from them.' : null,
        ];

        // Abandoned checkouts
        [$status, $note] = $state((bool) $s->cart_recovery_enabled, $shop ? null : 'Online ordering is off.');
        $recovered = AbandonedCheckout::query()->where('status', 'recovered')->where('recovered_at', '>=', $since)->with('order:id,total,currency')->get();
        $open = AbandonedCheckout::query()->abandoned()->where('active_at', '>=', $since)->count();
        $value = $recovered->sum(fn ($c) => (float) ($c->order?->total ?? 0));
        $cart = self::item('checkouts.remind', 'Recover abandoned checkouts', 'Saves checkouts once the customer types a phone number or email. Unfinished ones get a reminder email after 1 hour and another after 24 hours (with your discount code, if you choose one). You can also message them on WhatsApp from the list.', $status, $note, '/admin/abandoned-checkouts') + [
            'setting' => 'cart_recovery',
            'enabled' => (bool) $s->cart_recovery_enabled,
            'available' => $shop,
            'options' => ['cart_recovery_coupon_id' => $s->cart_recovery_coupon_id],
            'stats' => $recovered->isNotEmpty() || $open ? 'Last 30 days: '.$recovered->count().' recovered'.($value > 0 ? ' ('.\App\Support\Money::format($value).')' : '').", {$open} not finished." : null,
        ];

        // Unpaid online orders
        [$status, $note] = $state((bool) $s->payment_reminders_enabled, $online ? null : 'Only used when Paystack or Flutterwave is on.');
        $reminded = Order::query()->where('payment_reminded_at', '>=', $since);
        $paidAfter = (clone $reminded)->where('payment_status', 'paid')->count();
        $remindedCount = $reminded->count();
        $payment = self::item('payments.remind', 'Remind customers to finish paying', 'Online-payment orders still unpaid after 1 hour get one “Complete your payment” email with a link to pay, before they’re cancelled at '.Order::UNPAID_CANCEL_HOURS.' hours.', $status, $note, '/admin/orders') + [
            'setting' => 'payment_reminders',
            'enabled' => (bool) $s->payment_reminders_enabled,
            'available' => $online,
            'options' => [],
            'stats' => $remindedCount ? "Last 30 days: {$remindedCount} ".($remindedCount === 1 ? 'reminder' : 'reminders')." sent, {$paidAfter} paid afterwards." : null,
        ];

        return array_map(fn ($i) => $i + ['scheduled' => true], [$review, $cart, $payment]);
    }

    protected static function item(string $key, string $title, string $when, string $status, ?string $note, string $link, bool $tracked = true): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'when' => $when,
            'status' => $status,
            'note' => $note,
            'link' => $link,
            'tracked' => $tracked,
            'last' => $tracked ? self::lastRun($key) : null,
        ];
    }
}
