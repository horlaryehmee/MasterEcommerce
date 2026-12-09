<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Services\ExchangeRates;
use App\Support\Currency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MultiCurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected const PAYSTACK = 'sk_'.'test_abcdefghijklmnopqrstuvwxyz0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        // A naira shop (₦, no decimals) offering USD at ₦1,500 = $1, paid with Paystack.
        BusinessSetting::current()->update([
            'currency_code' => 'NGN',
            'currency_symbol' => '₦',
            'decimal_places' => 0,
            'shop_enabled' => true,
            'pay_on_delivery_enabled' => true,
            'pay_bank_transfer_enabled' => true,
            'bank_account_number' => '0123456789',
            'pay_paystack_enabled' => true,
            'paystack_mode' => 'test',
            'paystack_test_secret_key' => self::PAYSTACK,
            'multi_currency_enabled' => true,
            'currency_rate_mode' => 'fixed',
            'currency_fixed_rate' => 1500,
            'currency_rounding' => 'exact',
            'currency_default' => 'base',
            'paystack_second_currency' => true,
        ]);
        BusinessSetting::forgetResolved();
    }

    protected function settings(array $changes): void
    {
        BusinessSetting::current()->update($changes);
        BusinessSetting::forgetResolved();
    }

    protected function inUsd(): static
    {
        return $this->withSession(['currency' => 'USD']);
    }

    public function test_prices_convert_and_round_up_as_the_owner_chooses(): void
    {
        Currency::use('USD');

        // ₦25,000 at ₦1,500 = $16.666… → $16.67 (to the cent).
        $this->assertSame(16.67, Currency::price(25000));
        $this->settings(['currency_rounding' => 'whole']);
        $this->assertSame(17.0, Currency::price(25000));
        $this->settings(['currency_rounding' => '99']);
        $this->assertSame(16.99, Currency::price(25000));
        // Already whole: still rounds up past it, never down.
        $this->assertSame(10.99, Currency::price(15000));
        $this->assertSame(0.0, Currency::price(0));

        // Fees and coupon amounts are converted exactly, never rounded to .99.
        $this->assertSame(1.67, Currency::amount(2500));

        // In the store currency everything is untouched.
        Currency::use(null);
        $this->assertSame(25000.0, Currency::price(25000));
        $this->assertSame('₦25,000', \App\Support\Money::format(25000));
    }

    public function test_automatic_rate_adds_the_buffer_but_a_fixed_rate_is_used_as_typed(): void
    {
        $this->settings(['currency_rate_mode' => 'auto', 'currency_auto_rate' => 1500, 'currency_markup' => 5]);
        Currency::use('USD');
        // $16.67 + 5% = $17.50.
        $this->assertSame(17.5, Currency::price(25000));

        $this->settings(['currency_rate_mode' => 'fixed']);
        $this->assertSame(16.67, Currency::price(25000));
    }

    public function test_a_usd_store_can_offer_naira(): void
    {
        $this->settings(['currency_code' => 'USD', 'currency_symbol' => '$', 'decimal_places' => 2]);
        $this->assertSame('NGN', Currency::second());
        Currency::use('NGN');
        // $20 at ₦1,500 = ₦30,000.
        $this->assertSame(30000.0, Currency::price(20));
        $this->assertSame('₦30,000', \App\Support\Money::price(20));
    }

    public function test_the_switcher_shows_only_when_usd_shoppers_can_pay(): void
    {
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('currency.active', 'NGN')->where('currency.options.1.code', 'USD'));

        // No online payment accepts USD: no switcher (nobody can shop in a currency they can't pay in).
        $this->settings(['paystack_second_currency' => false]);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('currency', null));
        $this->assertFalse(Currency::available());

        // No rate yet: no switcher either.
        $this->settings(['paystack_second_currency' => true, 'currency_rate_mode' => 'auto', 'currency_auto_rate' => null]);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('currency', null));

        // Catalogue mode (no cart): prices only, so no payment needed.
        $this->settings(['currency_rate_mode' => 'fixed', 'shop_enabled' => false, 'paystack_second_currency' => false]);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('currency.options.1.code', 'USD'));
    }

    public function test_switching_currency_is_remembered_and_prices_follow(): void
    {
        $product = Product::factory()->create(['price' => 25000]);

        $this->get($product->url())->assertInertia(fn (Assert $p) => $p->where('product.price', '₦25,000'));

        $this->post('/currency', ['currency' => 'USD'])->assertRedirect();
        $this->get($product->url())->assertInertia(fn (Assert $p) => $p->where('product.price', '$16.67')->where('currency.active', 'USD'));

        // Unknown currencies are ignored.
        $this->post('/currency', ['currency' => 'EUR']);
        $this->get($product->url())->assertInertia(fn (Assert $p) => $p->where('currency.active', 'USD'));
    }

    public function test_first_time_visitors_see_the_owners_choice(): void
    {
        $this->settings(['currency_default' => 'second']);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('currency.active', 'USD'));

        // By country (Cloudflare's header): Nigeria sees naira, everyone else dollars.
        $this->settings(['currency_default' => 'auto']);
        $this->get('/', ['CF-IPCountry' => 'NG'])->assertInertia(fn (Assert $p) => $p->where('currency.active', 'NGN'));
        $this->get('/', ['CF-IPCountry' => 'GB'])->assertInertia(fn (Assert $p) => $p->where('currency.active', 'USD'));
        // No country header: the store currency.
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('currency.active', 'NGN'));
        // An explicit choice always wins.
        $this->withSession(['currency' => 'NGN'])->get('/', ['CF-IPCountry' => 'GB'])->assertInertia(fn (Assert $p) => $p->where('currency.active', 'NGN'));
    }

    public function test_cart_coupons_and_delivery_are_worked_out_in_usd(): void
    {
        $product = Product::factory()->create(['price' => 15000]);
        $zone = ShippingZone::query()->create(['name' => 'Lagos', 'sort_order' => 0]);
        $zone->locations()->create(['type' => 'state', 'code' => 'NG:LA']);
        $zone->methods()->create(['type' => 'flat_rate', 'title' => 'Courier', 'settings' => ['cost' => 3000], 'sort_order' => 0]);
        Coupon::query()->create(['code' => 'TAKE1500', 'discount_type' => 'fixed_cart', 'amount' => 1500, 'minimum_spend' => 20000]);

        $this->inUsd()->post('/cart', ['product_id' => $product->id, 'quantity' => 2]);
        // $10 × 2 = $20, above the ₦20,000 ($13.33) minimum.
        $this->inUsd()->post('/cart/coupon', ['coupon' => 'TAKE1500'])->assertSessionHasNoErrors();

        $this->inUsd()->get('/cart')->assertInertia(fn (Assert $p) => $p
            ->where('cart.items.0.unit_price', '$10.00')
            ->where('cart.subtotal', '$20.00')
            ->where('cart.coupon.discount_label', '$1.00'));

        Http::fake(['api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/usd']])]);
        $this->inUsd()->post('/checkout', [
            'customer_name' => 'Ada Obi', 'customer_phone' => '0801 234 5678', 'customer_email' => 'ada@example.com',
            'country' => 'NG', 'state' => 'LA', 'address' => '12 Allen Avenue', 'city' => 'Ikeja',
            'shipping_method' => $zone->methods()->first()->id, 'payment_method' => 'paystack',
        ])->assertRedirect('https://checkout.paystack.com/usd');

        $order = Order::firstOrFail();
        $this->assertSame('USD', $order->currency_code);
        $this->assertEqualsWithDelta(1500, (float) $order->exchange_rate, 0.0001);
        $this->assertSame('20.00', $order->subtotal);
        $this->assertSame('1.00', $order->discount_total);
        $this->assertSame('2.00', $order->delivery_fee); // ₦3,000
        $this->assertSame('21.00', $order->total);
        $this->assertSame(31500.0, $order->toBase($order->total));

        // Paystack charges exactly what the customer saw, in dollars (cents).
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/transaction/initialize') && $r['currency'] === 'USD' && $r['amount'] === 2100);
        $this->assertSame('USD', $order->payments()->first()->currency);
    }

    public function test_usd_shoppers_only_get_online_payments(): void
    {
        $product = Product::factory()->create(['price' => 15000]);
        $this->inUsd()->post('/cart', ['product_id' => $product->id]);

        $this->inUsd()->get('/checkout')->assertInertia(fn (Assert $p) => $p
            ->where('paymentMethods', [['value' => 'paystack', 'label' => 'Pay online (Paystack)']])
            ->where('currencyNote.code', 'USD')
            ->where('money.symbol', '$'));

        // Bank transfer can't be forced in USD.
        $this->inUsd()->post('/checkout', [
            'customer_name' => 'Ada Obi', 'customer_phone' => '0801 234 5678', 'customer_email' => 'ada@example.com',
            'country' => 'NG', 'state' => 'LA', 'address' => '12 Allen Avenue', 'city' => 'Ikeja', 'payment_method' => 'bank_transfer',
        ])->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());

        // In naira everything is offered as usual.
        $this->withSession(['currency' => 'NGN'])->get('/checkout')->assertInertia(fn (Assert $p) => $p->where('currencyNote', null)->where('paymentMethods', fn ($m) => count($m) === 3));
    }

    public function test_usd_orders_show_in_usd_and_count_in_naira(): void
    {
        $order = Order::query()->create([
            'customer_name' => 'Ada', 'customer_phone' => '0801', 'fulfilment' => 'delivery', 'shipping_country' => 'NG',
            'payment_method' => 'paystack', 'status' => 'pending', 'payment_status' => 'paid',
            'subtotal' => 20, 'discount_total' => 0, 'delivery_fee' => 0, 'total' => 20, 'currency_code' => 'USD', 'exchange_rate' => 1500,
        ]);
        Order::query()->create([
            'customer_name' => 'Bola', 'customer_phone' => '0802', 'fulfilment' => 'delivery', 'shipping_country' => 'NG',
            'payment_method' => 'delivery', 'status' => 'pending', 'payment_status' => 'unpaid',
            'subtotal' => 10000, 'discount_total' => 0, 'delivery_fee' => 0, 'total' => 10000, 'currency_code' => 'NGN',
        ]);

        $this->assertSame('$20.00', $order->toDetail()['total']);
        $this->assertSame('₦30,000', $order->toDetail()['total_in_store_currency']);

        // Revenue: ₦30,000 + ₦10,000, never "$20 + ₦10,000".
        $this->assertSame(40000.0, (float) (new \App\Services\Stats\Report('7d'))->totals()['revenue']);
    }

    public function test_admin_always_works_in_the_store_currency(): void
    {
        $this->actingAsAdmin();
        Product::factory()->create(['price' => 25000]);

        $this->withSession(['currency' => 'USD'])->get('/admin/products')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('products.data.0.price', '₦25,000'));
    }

    public function test_the_automatic_rate_updates_with_a_fallback_and_a_safety_check(): void
    {
        $this->settings(['currency_rate_mode' => 'auto', 'currency_auto_rate' => null]);
        // One fake whose answers the test changes as it goes.
        $erApi = null;
        $mirror = 1550.25;
        Http::fake(function ($request) use (&$erApi, &$mirror) {
            if (str_contains($request->url(), 'open.er-api.com')) {
                return $erApi ? Http::response(['result' => 'success', 'rates' => ['NGN' => $erApi]]) : Http::response([], 500);
            }

            return $mirror ? Http::response(['date' => '2026-12-08', 'usd' => ['ngn' => $mirror]]) : Http::response([], 503);
        });

        $this->assertTrue(app(ExchangeRates::class)->refresh()['ok']);
        BusinessSetting::forgetResolved();
        $s = BusinessSetting::current();
        $this->assertSame(1550.25, (float) $s->currency_auto_rate);
        $this->assertSame('Currency API', $s->currency_auto_rate_source);

        // A 50% jump (an API glitch?) is held back until the owner confirms.
        $erApi = 2400;
        $this->assertFalse(app(ExchangeRates::class)->refresh()['ok']);
        BusinessSetting::forgetResolved();
        $this->assertSame(1550.25, (float) BusinessSetting::current()->currency_auto_rate);
        $this->assertStringContainsString('wasn’t applied automatically', BusinessSetting::current()->currency_rate_problem);

        $this->assertTrue(app(ExchangeRates::class)->refresh(force: true)['ok']);
        BusinessSetting::forgetResolved();
        $this->assertSame(2400.0, (float) BusinessSetting::current()->currency_auto_rate);
        $this->assertNull(BusinessSetting::current()->currency_rate_problem);

        // Everything down: the last rate stays.
        $erApi = $mirror = null;
        $this->artisan('currency:update-rate')->assertFailed();
        BusinessSetting::forgetResolved();
        $this->assertSame(2400.0, (float) BusinessSetting::current()->currency_auto_rate);
    }

    public function test_admin_settings_save_and_explain(): void
    {
        $this->actingAsAdmin();
        $this->settings(['currency_rate_mode' => 'auto', 'currency_auto_rate' => null, 'multi_currency_enabled' => false]);
        Http::fake(['open.er-api.com/*' => Http::response(['result' => 'success', 'rates' => ['NGN' => 1367.46]])]);

        $form = ['multi_currency_enabled' => true, 'currency_rate_mode' => 'auto', 'currency_markup' => 3, 'currency_rounding' => '99', 'currency_default' => 'auto', 'paystack_second_currency' => true, 'flutterwave_second_currency' => false];

        // Switching on with an automatic rate fetches one straight away.
        $this->put('/admin/settings/multi-currency', $form)->assertSessionHas('success');
        BusinessSetting::forgetResolved();
        $this->assertSame(1367.46, (float) BusinessSetting::current()->currency_auto_rate);

        $this->get('/admin/settings?tab=currency')->assertInertia(fn (Assert $p) => $p
            ->where('multiCurrency.second', 'USD')
            ->where('multiCurrency.available', true)
            ->where('multiCurrency.rounding', '99')
            ->where('multiCurrency.gateways.paystack.accepts', true));

        // A fixed rate that's clearly a typo (1.5 instead of 1,500) is caught.
        $this->put('/admin/settings/multi-currency', ['currency_rate_mode' => 'fixed', 'currency_fixed_rate' => 1.5] + $form)->assertSessionHasErrors('currency_fixed_rate');
        $this->put('/admin/settings/multi-currency', ['currency_rate_mode' => 'fixed', 'currency_fixed_rate' => ''] + $form)->assertSessionHasErrors('currency_fixed_rate');
        $this->put('/admin/settings/multi-currency', ['currency_rate_mode' => 'fixed', 'currency_fixed_rate' => 1600] + $form)->assertSessionHasNoErrors();
    }
}
