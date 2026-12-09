<?php

namespace Tests\Feature;

use App\Mail\CheckoutReminder;
use App\Mail\PaymentReminder;
use App\Mail\ReviewRequest;
use App\Models\AbandonedCheckout;
use App\Models\BusinessSetting;
use App\Models\Coupon;
use App\Models\EmailOptOut;
use App\Models\Order;
use App\Models\Product;
use App\Services\SalesAutomations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Review requests, abandoned-checkout recovery and unpaid-order reminders. */
class SalesAutomationsTest extends TestCase
{
    use RefreshDatabase;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->settings(['shop_enabled' => true, 'reviews_enabled' => true, 'email' => 'owner@shop.test', 'business_name' => 'Kettle Co']);
        $this->product = Product::factory()->create(['price' => 10000, 'name' => 'Blue Kettle']);
    }

    protected function settings(array $values): void
    {
        BusinessSetting::current()->update($values);
        BusinessSetting::forgetResolved();
    }

    protected function run_(): array
    {
        return app(SalesAutomations::class)->run();
    }

    protected function checkout(array $details = []): void
    {
        $this->post('/cart', ['product_id' => $this->product->id]);
        $this->postJson('/checkout/draft', $details + ['customer_name' => 'Ada Obi', 'customer_phone' => '0801 234 5678', 'customer_email' => 'Ada@Example.com'])->assertOk();
    }

    protected function placeOrder(): Order
    {
        $this->post('/cart', ['product_id' => $this->product->id]);
        $this->post('/checkout', [
            'customer_name' => 'Ada Obi', 'customer_phone' => '0801 234 5678', 'customer_email' => 'ada@example.com',
            'country' => 'NG', 'state' => 'LA', 'address' => '12 Allen Avenue', 'city' => 'Ikeja', 'payment_method' => 'delivery',
        ])->assertRedirect();

        return Order::query()->latest('id')->firstOrFail();
    }

    /* Abandoned checkouts ------------------------------------------------ */

    public function test_checkouts_are_only_saved_when_recovery_is_on(): void
    {
        $this->checkout();
        $this->assertSame(0, AbandonedCheckout::query()->count());

        $this->settings(['cart_recovery_enabled' => true]);
        $this->checkout();
        $this->checkout(['customer_name' => 'Ada O.']); // typing more updates the same checkout

        $c = AbandonedCheckout::query()->sole();
        $this->assertSame('Ada O.', $c->customer_name);
        $this->assertSame('ada@example.com', $c->customer_email);
        $this->assertSame(3, $c->itemCount()); // the kettle was added to the cart three times
        $this->assertSame('Blue Kettle', $c->items[0]['name']);
        $this->assertStringContainsString('wa.me/2348012345678', $c->whatsappUrl());
    }

    public function test_reminders_go_out_after_an_hour_then_a_day_with_the_coupon(): void
    {
        $coupon = Coupon::query()->create(['code' => 'COMEBACK', 'discount_type' => 'percent', 'amount' => 10]);
        $this->settings(['cart_recovery_enabled' => true, 'cart_recovery_coupon_id' => $coupon->id]);
        $this->checkout();

        // Still typing: nothing yet.
        $this->assertSame(0, $this->run_()['checkouts']);

        $this->travel(61)->minutes();
        $this->assertSame(1, $this->run_()['checkouts']);
        Mail::assertSent(CheckoutReminder::class, fn (CheckoutReminder $m) => $m->step === 1 && $m->coupon === null && $m->hasTo('ada@example.com'));
        $this->assertSame(0, $this->run_()['checkouts']); // never twice

        $this->travel(25)->hours();
        $this->assertSame(1, $this->run_()['checkouts']);
        Mail::assertSent(CheckoutReminder::class, fn (CheckoutReminder $m) => $m->step === 2 && $m->coupon?->is($coupon));

        $this->travel(3)->days();
        $this->assertSame(0, $this->run_()['checkouts']); // two reminders at most
        $this->assertSame(1, \App\Support\Automations::lastRun('checkouts.remind')['ok'] ? 1 : 0);
    }

    public function test_placing_the_order_recovers_the_checkout_and_stops_reminders(): void
    {
        $this->settings(['cart_recovery_enabled' => true]);
        $this->checkout();
        $order = $this->placeOrder();

        $c = AbandonedCheckout::query()->sole();
        $this->assertSame('recovered', $c->status);
        $this->assertTrue($c->order->is($order));

        $this->travel(2)->hours();
        $this->assertSame(0, $this->run_()['checkouts']);
        Mail::assertNotSent(CheckoutReminder::class);
    }

    public function test_the_reminder_link_refills_the_cart_and_fills_in_the_checkout(): void
    {
        $coupon = Coupon::query()->create(['code' => 'COMEBACK', 'discount_type' => 'percent', 'amount' => 10]);
        $this->settings(['cart_recovery_enabled' => true]);
        $this->checkout();
        $c = AbandonedCheckout::query()->sole();

        // A different browser (e.g. the customer's phone).
        $this->flushSession();
        $this->get('/checkout/recover/'.$c->token)->assertForbidden(); // unsigned
        $this->get($c->recoveryUrl().'&coupon=COMEBACK')->assertForbidden(); // the code is part of the signature
        $this->get($c->recoveryUrl('COMEBACK'))->assertRedirect('/checkout');

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('prefill.customer_email', 'ada@example.com')
            ->where('prefill.customer_phone', '0801 234 5678')
            ->where('coupon.code', 'COMEBACK')
            ->has('items', 1));
    }

    public function test_no_reminders_after_unsubscribing_and_no_email_means_whatsapp_only(): void
    {
        $this->settings(['cart_recovery_enabled' => true]);
        $this->checkout();

        $url = EmailOptOut::link('ada@example.com');
        $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component('Storefront/Unsubscribe')->where('done', false));
        $this->post($url)->assertRedirect();
        $this->assertTrue(EmailOptOut::has('ADA@example.com'));

        $this->travel(2)->hours();
        $this->assertSame(0, $this->run_()['checkouts']);

        // Phone only: saved for WhatsApp follow-up, never emailed.
        $this->flushSession();
        $this->checkout(['customer_email' => '']);
        $this->assertSame(2, AbandonedCheckout::query()->count());
    }

    public function test_admin_list_and_dismiss(): void
    {
        $this->settings(['cart_recovery_enabled' => true]);
        $this->checkout();
        $this->travel(2)->hours();
        $this->actingAsAdmin();

        $this->get('/admin/abandoned-checkouts')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/AbandonedCheckouts')
            ->where('counts.open', 1)
            ->where('checkouts.data.0.name', 'Ada Obi')
            ->where('checkouts.data.0.whatsapp', fn ($url) => str_starts_with($url, 'https://wa.me/2348012345678?text=')));

        $c = AbandonedCheckout::query()->sole();
        $this->patch("/admin/abandoned-checkouts/{$c->id}")->assertSessionHas('success');
        $this->assertSame('dismissed', $c->fresh()->status);
        $this->assertSame(0, $this->run_()['checkouts']);
    }

    /* Review requests ---------------------------------------------------- */

    public function test_review_requests_go_out_once_after_the_chosen_days(): void
    {
        $this->settings(['review_requests_enabled' => true, 'review_request_days' => 3]);
        $order = $this->placeOrder();
        $order->update(['status' => 'completed']);
        $this->assertNotNull($order->fresh()->completed_at);

        $this->travel(2)->days();
        $this->assertSame(0, $this->run_()['reviews']);

        $this->travel(2)->days();
        $this->assertSame(1, $this->run_()['reviews']);
        $this->assertSame(0, $this->run_()['reviews']);
        Mail::assertSent(ReviewRequest::class, fn (ReviewRequest $m) => $m->hasTo('ada@example.com') && $m->products[0]->is($this->product));
    }

    public function test_orders_completed_before_switching_on_are_not_emailed_and_switching_off_stops_it(): void
    {
        $order = $this->placeOrder();
        $order->update(['status' => 'completed']);
        $this->travel(5)->days();
        $this->assertSame(0, $this->run_()['reviews']); // off

        $this->travel(40)->days();
        $this->settings(['review_requests_enabled' => true]);
        $this->assertSame(0, $this->run_()['reviews']); // too long ago
    }

    public function test_a_star_opens_the_review_form_filled_in_and_the_review_is_verified(): void
    {
        $order = $this->placeOrder();
        $order->update(['status' => 'completed']);
        $star = URL::temporarySignedRoute('reviews.start', now()->addDay(), ['token' => $order->token, 'product' => $this->product->id, 'rating' => 4]);

        $this->get($star)->assertRedirect($this->product->url().'#reviews');
        $this->get($this->product->url())->assertInertia(fn (Assert $p) => $p
            ->where('reviews.prefill.rating', 4)
            ->where('reviews.prefill.email', 'ada@example.com'));

        // A form shown a minute ago (the spam check rejects instant submissions).
        $token = \Illuminate\Support\Facades\Crypt::encryptString((string) (time() - 60));
        $this->post("/products/{$this->product->slug}/reviews", ['rating' => 4, 'name' => 'Ada Obi', 'email' => 'ada@example.com', 'body' => 'Boils fast and looks lovely.', 'website' => '', 'form_token' => $token])
            ->assertSessionHasNoErrors();
        // Submitted: the form is no longer filled in.
        $this->assertNull(session('review_prefill'));
        $this->assertTrue($this->product->reviews()->sole()->is_verified);

        // Already reviewed: the next request leaves this product out.
        $this->assertSame([], app(SalesAutomations::class)->productsToReview($order->fresh('items')));
    }

    /* Payment reminders -------------------------------------------------- */

    public function test_unpaid_online_orders_get_one_payment_reminder(): void
    {
        $order = $this->placeOrder();
        $order->update(['status' => 'awaiting_payment', 'payment_method' => 'paystack']);

        $this->travel(2)->hours();
        $this->assertSame(0, $this->run_()['payments']); // off

        $this->settings(['payment_reminders_enabled' => true]);
        $this->assertSame(1, $this->run_()['payments']);
        $this->assertSame(0, $this->run_()['payments']);
        Mail::assertSent(PaymentReminder::class, fn (PaymentReminder $m) => $m->hasTo('ada@example.com') && $m->order->is($order));
    }

    /* Admin settings ----------------------------------------------------- */

    public function test_automations_are_switched_on_and_set_up_from_the_automations_page(): void
    {
        $this->actingAsAdmin();
        $coupon = Coupon::query()->create(['code' => 'COMEBACK', 'discount_type' => 'percent', 'amount' => 10]);

        $this->put('/admin/automations/review_requests', ['enabled' => true, 'review_request_days' => 5])->assertSessionHas('success', 'Review requests is on.');
        $this->put('/admin/automations/cart_recovery', ['enabled' => true, 'cart_recovery_coupon_id' => $coupon->id])->assertSessionHasNoErrors();
        $this->put('/admin/automations/review_requests', ['enabled' => true, 'review_request_days' => 99])->assertSessionHasErrors('review_request_days');
        $this->put('/admin/automations/nope', ['enabled' => true])->assertNotFound();

        $s = BusinessSetting::query()->first();
        $this->assertTrue($s->review_requests_enabled);
        $this->assertSame(5, $s->review_request_days);
        $this->assertSame($coupon->id, $s->cart_recovery_coupon_id);

        $this->get('/admin/automations')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('groups.0.key', 'sales')
            ->where('groups.0.items.0.enabled', true)
            ->where('groups.0.items.1.options.cart_recovery_coupon_id', $coupon->id)
            ->where('coupons.0.id', $coupon->id));
    }

    public function test_emails_render(): void
    {
        $this->settings(['cart_recovery_enabled' => true]);
        $this->checkout();
        $order = $this->placeOrder();
        $coupon = Coupon::query()->create(['code' => 'COMEBACK', 'discount_type' => 'percent', 'amount' => 10]);

        $html = (new CheckoutReminder(AbandonedCheckout::query()->sole(), 2, $coupon))->render();
        $this->assertStringContainsString('COMEBACK', $html);
        $this->assertStringContainsString('Just for you: 10% off', $html);
        $this->assertStringContainsString('Complete my order', $html);

        $html = (new ReviewRequest($order->load('items'), [$this->product]))->render();
        $this->assertStringContainsString('How was your order?', $html);
        $this->assertSame(5, substr_count($html, '/review/'.$order->token.'/'.$this->product->id.'/'));

        $this->assertStringContainsString('Complete payment', (new PaymentReminder($order))->render());
    }
}
