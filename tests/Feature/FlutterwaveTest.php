<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Flutterwave;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FlutterwaveTest extends TestCase
{
    use RefreshDatabase;

    // Fake keys, split in two so secret scanners (e.g. GitHub push protection) don't flag them.
    protected const SECRET = 'FLWSECK'.'_TEST-abcdef0123456789abcdef0123456789-X';

    protected const LIVE = 'FLWSECK'.'-abcdef0123456789abcdef0123456789-X';

    protected const TEST_PUBLIC = 'FLWPUBK'.'_TEST-abcdef0123456789abcdef0123456789-X';

    protected const LIVE_PUBLIC = 'FLWPUBK'.'-abcdef0123456789abcdef0123456789-X';

    protected const HASH = 'a-long-webhook-secret-hash-123456';

    protected function setUp(): void
    {
        parent::setUp();
        BusinessSetting::current()->update([
            'shop_enabled' => true,
            'pay_on_delivery_enabled' => true,
            'pay_flutterwave_enabled' => true,
            'flutterwave_mode' => 'test',
            'flutterwave_test_secret_key' => self::SECRET,
            'flutterwave_test_public_key' => self::TEST_PUBLIC,
            'flutterwave_webhook_hash' => self::HASH,
            'currency_code' => 'NGN',
        ]);
        BusinessSetting::forgetResolved();
    }

    protected string $checkoutUrl = 'https://checkout.flutterwave.com/v3/hosted/pay/abc123';

    protected array $verifyData = [];

    protected bool $verifyUnavailable = false;

    protected bool $referenceUnknown = false;

    /** One fake for the whole test; the helpers change what it answers. */
    protected function fakeFlutterwave(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_ends_with($url, '/v3/payments')) {
                return Http::response(['status' => 'success', 'message' => 'Hosted Link', 'data' => ['link' => $this->checkoutUrl]]);
            }
            if (str_contains($url, '/v3/banks/')) {
                $ok = in_array($request->header('Authorization')[0] ?? '', ['Bearer '.self::SECRET, 'Bearer '.self::LIVE], true);

                return Http::response($ok ? ['status' => 'success', 'data' => []] : ['status' => 'error', 'message' => 'Invalid authorization key'], $ok ? 200 : 401);
            }
            if (str_contains($url, '/v3/transactions/')) {
                if ($this->verifyUnavailable) {
                    return Http::response([], 503);
                }
                if ($this->referenceUnknown) {
                    return Http::response(['status' => 'error', 'message' => 'No transaction was found for this id', 'data' => null], 400);
                }

                return Http::response(['status' => 'success', 'message' => 'Transaction fetched successfully', 'data' => $this->verifyData]);
            }

            return Http::response(['status' => 'error'], 404);
        });
    }

    protected function fakeInitialize(string $url = 'https://checkout.flutterwave.com/v3/hosted/pay/abc123'): void
    {
        $this->checkoutUrl = $url;
        $this->fakeFlutterwave();
    }

    protected function fakeVerify(Payment $payment, array $data = []): void
    {
        $this->fakeFlutterwave();
        $this->verifyData = $data + [
            'id' => 288200108,
            'tx_ref' => $payment->reference,
            'flw_ref' => 'FLW-MOCK-123',
            'amount' => $payment->amount / 100,
            'charged_amount' => $payment->amount / 100,
            'currency' => 'NGN',
            'status' => 'successful',
            'payment_type' => 'card',
            'processor_response' => 'Approved',
        ];
    }

    /** Places an order for ₦12,345.60 paid with Flutterwave. */
    protected function checkout(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        $product = Product::factory()->create(['price' => 12345.60]);
        $this->post('/cart', ['product_id' => $product->id]);

        return $this->post('/checkout', $overrides + [
            'customer_name' => 'Ada Obi',
            'customer_phone' => '0801 234 5678',
            'customer_email' => 'ada@example.com',
            'country' => 'NG',
            'state' => 'LA',
            'address' => '12 Allen Avenue',
            'city' => 'Ikeja',
            'payment_method' => 'flutterwave',
        ]);
    }

    public function test_flutterwave_is_offered_at_checkout_when_set_up(): void
    {
        $this->assertArrayHasKey('flutterwave', BusinessSetting::current()->paymentMethods());

        BusinessSetting::current()->update(['currency_code' => 'INR']);
        BusinessSetting::forgetResolved();
        $this->assertArrayNotHasKey('flutterwave', BusinessSetting::current()->paymentMethods());
    }

    public function test_checkout_sends_the_customer_to_flutterwave_with_the_server_side_amount(): void
    {
        $this->fakeInitialize();

        $this->checkout(['total' => 1, 'amount' => 1])->assertRedirect($this->checkoutUrl);

        $order = Order::firstOrFail();
        $payment = $order->payments()->firstOrFail();
        $this->assertSame('awaiting_payment', $order->status);
        $this->assertSame('flutterwave', $payment->provider);
        $this->assertSame('test', $payment->mode);
        $this->assertSame(1234560, $payment->amount);

        Http::assertSent(fn ($r) => $r->url() === 'https://api.flutterwave.com/v3/payments'
            && $r['amount'] == 12345.6 && $r['currency'] === 'NGN' && $r['tx_ref'] === $payment->reference
            && $r['redirect_url'] === route('payments.flutterwave.callback')
            && $r['customer']['email'] === 'ada@example.com'
            && $r->hasHeader('Authorization', 'Bearer '.self::SECRET));
    }

    public function test_online_payment_needs_an_email(): void
    {
        $this->fakeInitialize();
        $this->checkout(['customer_email' => ''])->assertSessionHasErrors('customer_email');
        $this->assertSame(0, Order::count());
    }

    public function test_a_non_flutterwave_checkout_url_is_never_followed(): void
    {
        $this->fakeInitialize('https://evil.example/flutterwave.com/phish');

        $response = $this->checkout();
        $order = Order::firstOrFail();
        $response->assertRedirect(route('orders.show', $order->token))->assertSessionHas('error');
        $this->assertSame('failed', $order->payments()->first()->status);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sandboxCheckoutUrls')]
    public function test_test_mode_accepts_flutterwaves_sandbox_checkout_host(string $url): void
    {
        $this->fakeInitialize($url);

        $this->checkout()->assertRedirect($url);
    }

    public static function sandboxCheckoutUrls(): array
    {
        return [
            'checkout-v2' => ['https://checkout-v2.dev-flutterwave.com/v3/hosted/pay/abc123'],
            'ravemodal' => ['https://ravemodal-dev.herokuapp.com/v3/hosted/pay/abc123'],
        ];
    }

    public function test_lookalike_domains_are_refused_even_in_test_mode(): void
    {
        $this->fakeInitialize('https://evil-dev-flutterwave.com/v3/hosted/pay/abc123');

        $this->checkout()->assertSessionHas('error');
    }

    public function test_the_sandbox_host_is_refused_for_live_payments(): void
    {
        BusinessSetting::current()->update(['flutterwave_mode' => 'live', 'flutterwave_live_secret_key' => self::LIVE]);
        $this->fakeInitialize('https://ravemodal-dev.herokuapp.com/v3/hosted/pay/abc123');

        $this->checkout()->assertSessionHas('error');
        $payment = Order::firstOrFail()->payments()->first();
        $this->assertSame('failed', $payment->status);
        $this->assertStringContainsString('ravemodal-dev.herokuapp.com', $payment->message);
    }

    public function test_callback_verifies_with_flutterwave_before_marking_paid(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $order = Order::firstOrFail();
        $payment = $order->payments()->first();
        $this->fakeVerify($payment);

        $this->get(route('payments.flutterwave.callback', ['status' => 'successful', 'tx_ref' => $payment->reference, 'transaction_id' => 288200108]))
            ->assertRedirect(route('orders.thanks'));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pending', $order->status);
        $this->assertSame('success', $payment->fresh()->status);
        $this->assertSame('288200108', $payment->fresh()->gateway_id);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.flutterwave.com/v3/transactions/288200108/verify');
    }

    public function test_status_in_the_redirect_is_never_trusted(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $order = Order::firstOrFail();
        $payment = $order->payments()->first();
        $this->fakeVerify($payment, ['status' => 'failed']);

        $this->get(route('payments.flutterwave.callback', ['status' => 'successful', 'tx_ref' => $payment->reference, 'transaction_id' => 1]))
            ->assertSessionHas('error');
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame('failed', $payment->fresh()->status);
    }

    public function test_a_transaction_for_another_reference_is_flagged_not_paid(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $order = Order::firstOrFail();
        $payment = $order->payments()->first();

        // A real, successful transaction id, but for a different (cheaper) order.
        $this->fakeVerify($payment, ['tx_ref' => 'NX9999-OTHERORDERAAAAAAAAAAAAA', 'amount' => 10]);
        $this->get(route('payments.flutterwave.callback', ['tx_ref' => $payment->reference, 'transaction_id' => 5]))->assertSessionHas('error');

        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame('flagged', $payment->fresh()->status);
    }

    public function test_underpaid_or_wrong_currency_payments_are_flagged(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $payment = Order::firstOrFail()->payments()->first();

        $this->fakeVerify($payment, ['currency' => 'USD']);
        $this->get(route('payments.flutterwave.callback', ['tx_ref' => $payment->reference]))->assertSessionHas('error');
        $this->assertSame('flagged', $payment->fresh()->status);
    }

    public function test_cancelling_on_flutterwave_shows_not_paid_and_offers_pay_now(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $order = Order::firstOrFail();
        $payment = $order->payments()->first();
        $this->referenceUnknown = true;

        $this->get(route('payments.flutterwave.callback', ['status' => 'cancelled', 'tx_ref' => $payment->reference]))
            ->assertRedirect(route('orders.show', $order->token))
            ->assertSessionHas('error', 'Payment cancelled. You haven’t been charged.');
        $this->assertSame('abandoned', $payment->fresh()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v3/transactions/verify_by_reference') && $r['tx_ref'] === $payment->reference);

        $this->get(route('orders.show', $order->token))->assertInertia(fn (Assert $p) => $p
            ->where('paymentState', 'not_paid')
            ->where('payUrl', route('orders.pay', $order->token)));

        // "Pay now" starts a fresh Flutterwave attempt.
        $this->fakeInitialize('https://checkout.flutterwave.com/v3/hosted/pay/retry');
        $this->post(route('orders.pay', $order->token))->assertRedirect('https://checkout.flutterwave.com/v3/hosted/pay/retry');
        $this->assertSame(2, $order->payments()->where('provider', 'flutterwave')->count());
    }

    public function test_callback_rejects_unknown_or_malformed_references(): void
    {
        Http::fake();
        $this->get('/payments/flutterwave/callback?tx_ref=NX1001-AAAAAAAAAAAAAAAAAAAAAAAA')->assertNotFound();
        $this->get("/payments/flutterwave/callback?tx_ref=1' OR '1'='1")->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_paystack_routes_ignore_flutterwave_payments(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $payment = Order::firstOrFail()->payments()->first();

        $this->get('/payments/paystack/callback?reference='.$payment->reference)->assertNotFound();
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_webhook_requires_the_secret_hash_and_is_re_verified(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $order = Order::firstOrFail();
        $payment = $order->payments()->first();

        $body = json_encode(['event' => 'charge.completed', 'data' => ['id' => 288200108, 'tx_ref' => $payment->reference, 'status' => 'successful', 'amount' => 12345.6, 'currency' => 'NGN']]);

        // Forged: no / wrong hash.
        $this->call('POST', '/payments/flutterwave/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(401);
        $this->call('POST', '/payments/flutterwave/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_VERIF_HASH' => 'wrong'], $body)->assertStatus(401);
        $this->assertSame('unpaid', $order->fresh()->payment_status);

        // Right hash, but Flutterwave's API says it failed: still not paid.
        $signed = ['CONTENT_TYPE' => 'application/json', 'HTTP_VERIF_HASH' => self::HASH];
        $this->fakeVerify($payment, ['status' => 'failed']);
        $this->call('POST', '/payments/flutterwave/webhook', [], [], [], $signed, $body)->assertOk();
        $this->assertSame('unpaid', $order->fresh()->payment_status);

        // Right hash and verified: paid. Repeats are harmless.
        $this->fakeVerify($payment);
        $this->call('POST', '/payments/flutterwave/webhook', [], [], [], $signed, $body)->assertOk();
        $this->call('POST', '/payments/flutterwave/webhook', [], [], [], $signed, $body)->assertOk();
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, Payment::where('status', 'success')->count());
    }

    public function test_webhook_asks_for_a_retry_when_verification_is_unavailable(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $payment = Order::firstOrFail()->payments()->first();
        $this->verifyUnavailable = true;

        $body = json_encode(['event' => 'charge.completed', 'data' => ['id' => 1, 'tx_ref' => $payment->reference, 'status' => 'successful']]);
        $this->call('POST', '/payments/flutterwave/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_VERIF_HASH' => self::HASH], $body)->assertStatus(503);
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_webhooks_are_rejected_until_a_secret_hash_is_set(): void
    {
        BusinessSetting::current()->update(['flutterwave_webhook_hash' => null]);
        BusinessSetting::forgetResolved();

        $this->call('POST', '/payments/flutterwave/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_VERIF_HASH' => ''], '{}')->assertStatus(401);
    }

    public function test_unpaid_flutterwave_orders_are_checked_then_cancelled_after_a_day(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $order = Order::firstOrFail();
        $this->referenceUnknown = true;

        $this->travel(25)->hours();
        $this->artisan('orders:cancel-unpaid')->expectsOutput('1 unpaid order cancelled.');
        $this->assertSame('cancelled', $order->fresh()->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v3/transactions/verify_by_reference'));
    }

    public function test_a_late_payment_is_recorded_instead_of_cancelling(): void
    {
        $this->fakeInitialize();
        $this->checkout();
        $order = Order::firstOrFail();
        $this->fakeVerify($order->payments()->first());

        $this->travel(25)->hours();
        $this->artisan('orders:cancel-unpaid')->expectsOutput('0 unpaid orders cancelled.');
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_secrets_are_encrypted_and_never_sent_to_the_browser(): void
    {
        $this->actingAsAdmin();

        foreach (['flutterwave_test_secret_key' => self::SECRET, 'flutterwave_webhook_hash' => self::HASH] as $column => $secret) {
            $this->assertStringNotContainsString($secret, (string) \DB::table('business_settings')->value($column));
        }

        $response = $this->get('/admin/settings?tab=shop')->assertOk();
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        $this->assertStringNotContainsString(self::HASH, $response->getContent());
        $response->assertInertia(fn (Assert $p) => $p
            ->where('flutterwave.keys.test.hint', 'FLWSECK_TEST-…89-X')
            ->where('flutterwave.webhook_hash_saved', true)
            ->where('flutterwave.webhook_url', route('payments.flutterwave.webhook'))
            ->missing('settings.flutterwave_test_secret_key')
            ->missing('settings.flutterwave_webhook_hash'));
    }

    protected function saveShop(array $data): \Illuminate\Testing\TestResponse
    {
        $this->fakeFlutterwave();

        return $this->put('/admin/settings/shop', $data + ['shop_enabled' => true, 'pay_flutterwave_enabled' => true, 'pay_on_delivery_enabled' => true, 'flutterwave_test_public_key' => self::TEST_PUBLIC]);
    }

    public function test_mixed_up_keys_are_caught_with_a_clear_message(): void
    {
        $this->actingAsAdmin();

        $this->saveShop(['flutterwave_live_secret_key' => self::SECRET])->assertSessionHasErrors(['flutterwave_live_secret_key' => 'This is a TEST key. The live secret key starts with FLWSECK-. In Flutterwave, switch the dashboard to Live mode to copy it.']);
        $this->saveShop(['flutterwave_test_secret_key' => self::LIVE])->assertSessionHasErrors('flutterwave_test_secret_key');
        $this->saveShop(['flutterwave_live_secret_key' => self::LIVE_PUBLIC])->assertSessionHasErrors('flutterwave_live_secret_key');
        $this->saveShop(['flutterwave_live_public_key' => self::LIVE])->assertSessionHasErrors('flutterwave_live_public_key');
        $this->saveShop(['flutterwave_test_public_key' => self::LIVE_PUBLIC])->assertSessionHasErrors('flutterwave_test_public_key');
        $this->saveShop(['flutterwave_live_secret_key' => 'FLWSECK-not a key'])->assertSessionHasErrors('flutterwave_live_secret_key');

        // Right shape, but Flutterwave doesn't recognise it.
        $this->saveShop(['flutterwave_live_secret_key' => 'FLWSECK'.'-ffffffffffffffffffffffffffffffff-X'])->assertSessionHasErrors('flutterwave_live_secret_key');

        // Live mode needs a live key.
        $this->saveShop(['flutterwave_mode' => 'live'])->assertSessionHasErrors('flutterwave_live_secret_key');

        // Weak webhook hash.
        $this->saveShop(['flutterwave_webhook_hash' => 'short'])->assertSessionHasErrors('flutterwave_webhook_hash');

        BusinessSetting::forgetResolved();
        $this->assertNull(BusinessSetting::current()->flutterwave_live_secret_key);
    }

    public function test_enabling_needs_a_webhook_hash(): void
    {
        BusinessSetting::current()->update(['flutterwave_webhook_hash' => null]);
        BusinessSetting::forgetResolved();
        $this->actingAsAdmin();

        $this->saveShop([])->assertSessionHasErrors('flutterwave_webhook_hash');
        $this->saveShop(['flutterwave_webhook_hash' => self::HASH])->assertSessionHasNoErrors();
        BusinessSetting::forgetResolved();
        $this->assertSame(self::HASH, app(Flutterwave::class)->webhookHash());
    }

    public function test_switching_to_live_mode_with_valid_keys(): void
    {
        $this->actingAsAdmin();
        $this->get('/admin')->assertInertia(fn (Assert $p) => $p->where('admin.payments_test_mode', ['Flutterwave']));

        $this->saveShop(['flutterwave_mode' => 'live', 'flutterwave_live_secret_key' => self::LIVE])->assertSessionHasErrors('flutterwave_live_public_key');
        $this->saveShop(['flutterwave_mode' => 'live', 'flutterwave_live_secret_key' => self::LIVE, 'flutterwave_live_public_key' => self::LIVE_PUBLIC])->assertSessionHasNoErrors();

        BusinessSetting::forgetResolved();
        $s = BusinessSetting::current();
        $this->assertSame('live', $s->flutterwave_mode);
        $this->assertSame(self::LIVE, app(Flutterwave::class)->secretKey($s));
        // Blank fields keep the saved test key and webhook hash.
        $this->assertSame(self::SECRET, $s->flutterwave_test_secret_key);
        $this->assertSame(self::HASH, $s->flutterwave_webhook_hash);

        $this->get('/admin')->assertInertia(fn (Assert $p) => $p->where('admin.payments_test_mode', []));
    }

    public function test_a_test_key_saved_in_the_live_slot_is_never_used(): void
    {
        BusinessSetting::current()->update(['flutterwave_mode' => 'live', 'flutterwave_live_secret_key' => self::SECRET]);
        BusinessSetting::forgetResolved();

        $this->assertNull(app(Flutterwave::class)->secretKey());
        $this->assertFalse(app(Flutterwave::class)->ready());
    }

    public function test_keys_in_env_win_over_saved_ones(): void
    {
        config(['services.flutterwave.mode' => 'live', 'services.flutterwave.live_secret_key' => self::LIVE, 'services.flutterwave.webhook_hash' => 'from-env-hash-0123456789']);

        $fw = app(Flutterwave::class);
        $this->assertSame('live', $fw->mode());
        $this->assertSame(self::LIVE, $fw->secretKey());
        $this->assertTrue($fw->validWebhookHash('from-env-hash-0123456789'));
        $this->assertFalse($fw->validWebhookHash(self::HASH));
    }
}
