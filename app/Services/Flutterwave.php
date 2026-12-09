<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Flutterwave online payments (Flutterwave Standard: the hosted checkout page).
 *
 * Follows the same rules as App\Services\Paystack:
 *  - The amount is always worked out on the server from the saved order.
 *  - An order is marked paid only after THIS server asks Flutterwave directly
 *    (GET /transactions/…/verify) and the tx_ref, exact amount and currency all
 *    match. A redirect or a webhook on its own is never trusted.
 *  - Webhooks must carry the secret hash (verif-hash header), compared in
 *    constant time, and are then re-verified with the API anyway.
 *  - Settling is idempotent and done under row locks (see SettlesPayments).
 *  - Secret keys and the webhook hash are stored encrypted (or in .env) and never
 *    sent to the browser. Test and live keys are kept apart, and a key only works
 *    in its own mode.
 */
class Flutterwave
{
    use Concerns\SettlesPayments;

    /** Currencies Flutterwave Standard can charge in. */
    public const CURRENCIES = ['NGN', 'GHS', 'KES', 'UGX', 'TZS', 'RWF', 'ZAR', 'ZMW', 'MWK', 'XAF', 'XOF', 'EGP', 'USD', 'GBP', 'EUR'];

    /** FLWSECK_TEST-…-X (test) or FLWSECK-…-X (live). */
    public const KEY_PATTERN = '/^FLWSECK(_TEST)?-[A-Za-z0-9]{10,100}-X$/';

    public const PUBLIC_KEY_PATTERN = '/^FLWPUBK(_TEST)?-[A-Za-z0-9]{10,100}-X$/';

    public const MODES = ['test' => 'Test mode', 'live' => 'Live mode'];

    /** Flutterwave's hosted checkout lives on flutterwave.com. We only ever redirect customers there. */
    protected const CHECKOUT_DOMAIN = 'flutterwave.com';

    /** In test mode Flutterwave hosts its sandbox checkout on these instead; never accepted for live payments. */
    protected const TEST_CHECKOUT_DOMAINS = ['dev-flutterwave.com', 'ravemodal-dev.herokuapp.com'];

    public function name(): string
    {
        return 'Flutterwave';
    }

    public static function secretKeyPrefix(string $mode): string
    {
        return $mode === 'live' ? 'FLWSECK-' : 'FLWSECK_TEST-';
    }

    public static function publicKeyPrefix(string $mode): string
    {
        return $mode === 'live' ? 'FLWPUBK-' : 'FLWPUBK_TEST-';
    }

    /** Which mode a key belongs to, from its prefix. */
    protected static function keyMode(string $key, string $pattern): ?string
    {
        return preg_match($pattern, $key, $m) ? (($m[1] ?? '') === '_TEST' ? 'test' : 'live') : null;
    }

    /** The mode in use: .env (FLUTTERWAVE_MODE) wins over the dashboard switch. */
    public function mode(?BusinessSetting $s = null): string
    {
        $mode = config('services.flutterwave.mode') ?: ($s ?? BusinessSetting::current())->flutterwave_mode;

        return $mode === 'live' ? 'live' : 'test';
    }

    public function modeFromEnv(): bool
    {
        return in_array(config('services.flutterwave.mode'), ['test', 'live'], true);
    }

    /** The secret key for a mode (default: the mode in use). .env keys win over saved ones. */
    public function secretKey(?BusinessSetting $s = null, ?string $mode = null): ?string
    {
        $s ??= BusinessSetting::current();
        $mode ??= $this->mode($s);
        $key = config("services.flutterwave.{$mode}_secret_key") ?: $s->{"flutterwave_{$mode}_secret_key"};

        // A key only counts for the mode it belongs to: a test key is never used as the live key.
        return is_string($key) && self::keyMode($key, self::KEY_PATTERN) === $mode ? $key : null;
    }

    public function keyFromEnv(string $mode): bool
    {
        return filled(config("services.flutterwave.{$mode}_secret_key"));
    }

    /** The public key for a mode (default: the mode in use). Only accepted for its own mode. */
    public function publicKey(?BusinessSetting $s = null, ?string $mode = null): ?string
    {
        $s ??= BusinessSetting::current();
        $mode ??= $this->mode($s);
        $key = config("services.flutterwave.{$mode}_public_key") ?: $s->{"flutterwave_{$mode}_public_key"};

        return is_string($key) && self::keyMode($key, self::PUBLIC_KEY_PATTERN) === $mode ? $key : null;
    }

    public function publicKeyFromEnv(string $mode): bool
    {
        return filled(config("services.flutterwave.{$mode}_public_key"));
    }

    /** The webhook secret hash (.env wins over the saved one). */
    public function webhookHash(?BusinessSetting $s = null): ?string
    {
        $hash = config('services.flutterwave.webhook_hash') ?: ($s ?? BusinessSetting::current())->flutterwave_webhook_hash;

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    public function webhookHashFromEnv(): bool
    {
        return filled(config('services.flutterwave.webhook_hash'));
    }

    /** Explains what's wrong with a secret key pasted into the field for $mode, or null if it looks right. */
    public static function keyProblem(string $key, string $mode): ?string
    {
        $key = trim($key);
        $other = $mode === 'live' ? 'test' : 'live';
        $prefix = self::secretKeyPrefix($mode);

        return match (true) {
            str_starts_with($key, 'FLWPUBK') => 'This is your public key. Paste the secret key instead: it starts with '.$prefix.'.',
            str_starts_with($key, 'FLWSECK') && self::keyMode($key, self::KEY_PATTERN) === $other => 'This is a '.strtoupper($other).' key. The '.$mode.' secret key starts with '.$prefix.'. In Flutterwave, switch the dashboard to '.ucfirst($mode).' mode to copy it.',
            ! preg_match(self::KEY_PATTERN, $key) => 'This doesn’t look like a Flutterwave secret key. It starts with '.$prefix.' and ends with -X, with no spaces.',
            default => null,
        };
    }

    /** Like keyProblem(), for a public key pasted into the field for $mode. */
    public static function publicKeyProblem(string $key, string $mode): ?string
    {
        $key = trim($key);
        $other = $mode === 'live' ? 'test' : 'live';
        $prefix = self::publicKeyPrefix($mode);

        return match (true) {
            str_starts_with($key, 'FLWSECK') => 'This is your SECRET key. Paste the public key here instead: it starts with '.$prefix.'. Keep the secret key private.',
            str_starts_with($key, 'FLWPUBK') && self::keyMode($key, self::PUBLIC_KEY_PATTERN) === $other => 'This is a '.strtoupper($other).' public key. The '.$mode.' public key starts with '.$prefix.'. In Flutterwave, switch the dashboard to '.ucfirst($mode).' mode to copy it.',
            ! preg_match(self::PUBLIC_KEY_PATTERN, $key) => 'This doesn’t look like a Flutterwave public key. It starts with '.$prefix.' and ends with -X, with no spaces.',
            default => null,
        };
    }

    /** Flutterwave is switched on and running with test keys (no real money). */
    public function inTestMode(?BusinessSetting $s = null): bool
    {
        $s ??= BusinessSetting::current();

        return (bool) $s->pay_flutterwave_enabled && $this->mode($s) === 'test';
    }

    /** A key for the current mode, and a currency (default: the store's) Flutterwave can charge. */
    public function ready(?BusinessSetting $s = null, ?string $currency = null): bool
    {
        $s ??= BusinessSetting::current();
        $currency = strtoupper($currency ?? (string) $s->currency_code);

        return $this->secretKey($s) !== null && in_array($currency, self::CURRENCIES, true);
    }

    /** Asks Flutterwave whether the key works. Returns null when it does, otherwise a message for the admin. */
    public function checkKey(string $key): ?string
    {
        try {
            $response = Http::baseUrl(config('services.flutterwave.base_url'))->withToken($key)->acceptJson()
                ->timeout(15)->connectTimeout(8)->get('/banks/NG');
        } catch (ConnectionException) {
            return 'Couldn’t reach Flutterwave to check this key. Check your internet connection and try again.';
        }

        return match (true) {
            $response->successful() => null,
            in_array($response->status(), [401, 403], true) => 'Flutterwave rejected this key. It may be mistyped or revoked: copy it again from Flutterwave → Settings → API Keys.',
            default => 'Flutterwave couldn’t check this key right now (error '.$response->status().'). Please try again in a moment.',
        };
    }

    /** Start a payment for the order and return Flutterwave's checkout URL to send the customer to. */
    public function initialize(Order $order, ?string $ip = null): string
    {
        if (! $order->awaitsOnlinePayment()) {
            throw new RuntimeException('This order can’t be paid online.');
        }
        if (blank($order->customer_email)) {
            throw new RuntimeException('An email address is needed to pay online.');
        }

        $s = BusinessSetting::current();
        $currency = strtoupper((string) ($order->currency_code ?: $s->currency_code));
        $amount = self::toSubunit($order->total);
        if ($amount < 100) {
            throw new RuntimeException('The order total is too small to pay online.');
        }

        $payment = DB::transaction(function () use ($order, $s, $amount, $currency, $ip) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! $order->awaitsOnlinePayment()) {
                throw new RuntimeException('This order can no longer be paid online.');
            }

            return $order->payments()->create([
                'provider' => 'flutterwave',
                // Unguessable, unique, and tied to the order number for easy support lookups.
                'reference' => 'NX'.$order->number.'-'.Str::upper(Str::random(24)),
                'amount' => $amount,
                'currency' => $currency,
                'status' => 'pending',
                'mode' => $this->mode($s),
                'ip_address' => $ip,
            ]);
        });

        try {
            $response = $this->request()->post('/payments', [
                'tx_ref' => $payment->reference,
                // Flutterwave takes the amount in the main unit (naira, cedis…), not kobo.
                'amount' => round($amount / 100, 2),
                'currency' => $currency,
                'redirect_url' => route('payments.flutterwave.callback'),
                'customer' => array_filter([
                    'email' => $order->customer_email,
                    'name' => $order->customer_name,
                    'phonenumber' => $order->customer_phone,
                ]),
                'customizations' => array_filter([
                    'title' => Str::limit((string) $s->business_name, 60, ''),
                    'description' => 'Order #'.$order->number,
                ]),
                'meta' => ['order_number' => $order->number],
            ]);
        } catch (ConnectionException $e) {
            $payment->forceFill(['status' => 'failed', 'message' => 'Flutterwave could not be reached.'])->save();
            Log::warning('Flutterwave unreachable', ['order' => $order->number, 'error' => $e->getMessage()]);

            throw new RuntimeException('We couldn’t reach the payment provider just now. Please try again in a moment.');
        }

        $url = (string) $response->json('data.link');
        $started = $response->successful() && $response->json('status') === 'success';
        if (! $started || ! $this->isCheckoutUrl($url, $payment->mode)) {
            // Flutterwave said yes but sent a link we don't trust: record that, not its "Hosted Link" message.
            $reason = $started ? 'Flutterwave returned a checkout link on an unexpected address ('.(parse_url($url, PHP_URL_HOST) ?: 'none').').' : (string) $response->json('message', 'Could not start the payment.');
            $payment->forceFill(['status' => 'failed', 'message' => Str::limit($reason, 250)])->save();
            Log::warning('Flutterwave initialize failed', ['order' => $order->number, 'mode' => $payment->mode, 'http' => $response->status(), 'message' => $response->json('message'), 'link_host' => parse_url($url, PHP_URL_HOST) ?: null]);

            throw new RuntimeException('We couldn’t start the payment just now. Please try again in a moment.');
        }

        return $url;
    }

    /**
     * Ask Flutterwave for the transaction's real outcome and record it.
     * $transactionId (from the redirect or webhook) is checked directly when
     * given; otherwise the payment is looked up by its tx_ref.
     * Returns null when verification is unavailable and should be retried.
     */
    public function verify(Payment $payment, string|int|null $transactionId = null): ?Payment
    {
        if ($payment->status === 'success') {
            return $payment;
        }

        if (! $this->secretKey(null, $payment->mode)) {
            return null;
        }

        $transactionId = is_numeric($transactionId) && (int) $transactionId > 0 ? (int) $transactionId : null;

        try {
            // Checked with the key of the mode it was made in (a test payment stays a test payment).
            $response = $transactionId
                ? $this->request($payment->mode)->get('/transactions/'.$transactionId.'/verify')
                : $this->request($payment->mode)->get('/transactions/verify_by_reference', ['tx_ref' => $payment->reference]);
        } catch (ConnectionException $e) {
            Log::warning('Flutterwave verify unreachable', ['reference' => $payment->reference, 'error' => $e->getMessage()]);

            return null;
        }

        // Flutterwave has no transaction with this reference: the payment page was never completed.
        if (! $transactionId && $response->json('status') === 'error' && str_contains(strtolower((string) $response->json('message')), 'no transaction')) {
            return $this->settle($payment, ['status' => 'abandoned', 'gateway_response' => 'Payment page closed before paying.']);
        }

        if (! $response->successful() || $response->json('status') !== 'success' || ! is_string($response->json('data.status'))) {
            Log::warning('Flutterwave verify failed', ['reference' => $payment->reference, 'http' => $response->status(), 'message' => $response->json('message')]);

            return null;
        }

        return $this->settle($payment, $this->normalise((array) $response->json('data')));
    }

    /** Flutterwave's transaction → the shape SettlesPayments::settle() expects. */
    protected function normalise(array $data): array
    {
        try {
            $amount = isset($data['amount']) && is_numeric($data['amount']) ? self::toSubunit(is_string($data['amount']) ? $data['amount'] : (float) $data['amount']) : 0;
        } catch (RuntimeException) {
            $amount = 0;
        }

        return [
            'status' => match (strtolower((string) ($data['status'] ?? ''))) {
                'successful' => 'success',
                'failed' => 'failed',
                'cancelled' => 'abandoned',
                default => 'pending',
            },
            'reference' => $data['tx_ref'] ?? null,
            'amount' => $amount,
            'currency' => $data['currency'] ?? null,
            'id' => $data['id'] ?? null,
            'channel' => $data['payment_type'] ?? null,
            'gateway_response' => $data['processor_response'] ?? null,
        ];
    }

    /** Constant-time check of the verif-hash header against the secret hash set in Flutterwave. */
    public function validWebhookHash(?string $header): bool
    {
        $hash = $this->webhookHash();

        return $hash !== null && is_string($header) && $header !== '' && hash_equals($hash, $header);
    }

    protected function isCheckoutUrl(string $url, ?string $mode = null): bool
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        $domains = $mode === 'test' ? [self::CHECKOUT_DOMAIN, ...self::TEST_CHECKOUT_DOMAINS] : [self::CHECKOUT_DOMAIN];
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    protected function request(?string $mode = null): PendingRequest
    {
        $secret = $this->secretKey(null, in_array($mode, ['test', 'live'], true) ? $mode : null) ?? throw new RuntimeException('Flutterwave is not set up.');

        return Http::baseUrl(config('services.flutterwave.base_url'))
            ->withToken($secret)
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->connectTimeout(10)
            // TLS certificates are always verified (Laravel's default); never turn that off.
            ->retry(2, 300, fn ($e) => $e instanceof ConnectionException, throw: false);
    }
}
