<?php

namespace Tests\Feature;

use App\Mail\OrderPlaced;
use App\Mail\OrderUpdated;
use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\OrderDownload;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Services\DigitalFiles;
use App\Support\Themes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DigitalProductsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DigitalFiles::DISK);
    }

    protected function enableShop(array $settings = []): BusinessSetting
    {
        $s = BusinessSetting::current();
        $s->update($settings + [
            'shop_enabled' => true,
            'whatsapp_number' => '2348012345678',
            'email' => 'owner@shop.test',
            'pay_bank_transfer_enabled' => true,
            'bank_account_number' => '0123456789',
            'email_customer_updates' => true,
            'email_customer_new_order' => true,
        ]);
        BusinessSetting::forgetResolved();

        return $s;
    }

    /** A published digital product with one private file. */
    protected function ebook(array $attrs = [], string $file = 'guide.pdf'): Product
    {
        $product = Product::factory()->create($attrs + ['type' => 'digital', 'price' => 5000, 'name' => 'Budget Planner']);
        Storage::disk(DigitalFiles::DISK)->put('2026/11/abc.pdf', 'PDF-CONTENT');
        $product->files()->create(['name' => 'The planner', 'kind' => 'file', 'path' => '2026/11/abc.pdf', 'original_name' => $file, 'size' => 11]);
        $product->syncDigitalFormats();

        return $product->fresh();
    }

    protected function buyer(array $overrides = []): array
    {
        return $overrides + [
            'customer_name' => 'Ada Obi',
            'customer_phone' => '0801 234 5678',
            'customer_email' => 'ada@example.com',
            'payment_method' => 'bank_transfer',
        ];
    }

    protected function placeOrder(Product $product, array $data = []): Order
    {
        $this->post('/cart', ['product_id' => $product->id])->assertSessionHasNoErrors();
        $this->post('/checkout', $this->buyer($data))->assertSessionHasNoErrors();

        return Order::query()->latest('id')->firstOrFail();
    }

    public function test_admin_creates_a_digital_product_with_private_files_and_links(): void
    {
        $this->actingAsAdmin()->post('/admin/products', [
            'name' => 'Lightroom Presets',
            'price' => 7500,
            'availability' => 'in_stock',
            'status' => 'published',
            'type' => 'digital',
            'download_limit' => 3,
            'download_expiry_days' => 30,
            'new_files' => [UploadedFile::fake()->create('presets.zip', 200, 'application/zip')],
            'new_file_names' => ['All 40 presets'],
            'new_links' => [['name' => 'Video tutorial', 'url' => 'https://vimeo.com/123']],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->where('name', 'Lightroom Presets')->firstOrFail();
        $this->assertTrue($product->isDigital());
        $this->assertSame(['ZIP', 'LINK'], $product->formatList());
        $this->assertSame('Download up to 3 times within 30 days of purchase', $product->downloadTerms());

        [$zip, $link] = $product->files->all();
        $this->assertSame('All 40 presets', $zip->name);
        $this->assertSame('presets.zip', $zip->original_name);
        // Kept on the private disk, under a random name, never in public storage.
        Storage::disk(DigitalFiles::DISK)->assertExists($zip->path);
        $this->assertStringNotContainsString('presets', $zip->path);
        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->assertSame('https://vimeo.com/123', $link->url);

        // The product page lists what you get, but never where the files are.
        $this->get($product->url())->assertInertia(fn (Assert $page) => $page
            ->where('product.is_digital', true)
            ->where('product.files.0.name', 'All 40 presets')
            ->where('product.files.0.format', 'ZIP')
            ->missing('product.files.0.path')
            ->where('product.files.1.is_link', true)
            ->missing('product.files.1.url'));
    }

    public function test_digital_products_need_a_file_to_go_on_sale_and_server_scripts_are_refused(): void
    {
        $base = ['name' => 'Course', 'price' => 100, 'availability' => 'in_stock', 'type' => 'digital'];

        $this->actingAsAdmin()->post('/admin/products', $base + ['status' => 'published'])->assertSessionHasErrors('new_files');
        $this->post('/admin/products', $base + ['status' => 'draft'])->assertSessionHasNoErrors();

        $this->post('/admin/products', $base + ['name' => 'Bad', 'status' => 'draft', 'new_files' => [UploadedFile::fake()->create('shell.php', 1)]])
            ->assertSessionHasErrors('new_files.0');
        $this->assertDatabaseMissing('products', ['name' => 'Bad']);
    }

    public function test_removing_a_file_deletes_it_from_storage(): void
    {
        $product = $this->ebook();
        $file = $product->files->first();

        $this->actingAsAdmin()->put("/admin/products/{$product->id}", [
            'name' => $product->name, 'price' => 5000, 'availability' => 'in_stock', 'status' => 'draft', 'type' => 'digital',
            'remove_files' => [$file->id],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('product_files', ['id' => $file->id]);
        Storage::disk(DigitalFiles::DISK)->assertMissing($file->path);
        $this->assertNull($product->fresh()->digital_formats);
    }

    public function test_digital_only_checkout_needs_no_address_but_an_email(): void
    {
        $this->enableShop();
        $product = $this->ebook();

        $this->post('/cart', ['product_id' => $product->id, 'quantity' => 3]);
        // One copy of a download is enough.
        $this->get('/cart')->assertInertia(fn (Assert $page) => $page->where('cart.items.0.quantity', 1)->where('cart.items.0.is_digital', true));

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
            ->where('digitalOnly', true)
            ->where('shippingConfigured', false)
            // Downloads can't be paid "on delivery".
            ->where('paymentMethods', fn ($methods) => ! collect($methods)->contains('value', 'delivery')));

        $this->post('/checkout', $this->buyer(['customer_email' => '']))->assertSessionHasErrors('customer_email');
        $this->post('/checkout', $this->buyer(['payment_method' => 'delivery']))->assertSessionHasErrors('payment_method');
        $this->post('/checkout', $this->buyer())->assertSessionHasNoErrors();

        $order = Order::query()->with('items')->firstOrFail();
        $this->assertSame('digital', $order->fulfilment);
        $this->assertNull($order->address);
        $this->assertSame(5000.0, (float) $order->total);
        $this->assertTrue($order->items->first()->is_digital);
        $this->assertSame(1, $order->items->first()->quantity);
        // Not paid yet: no downloads.
        $this->assertSame(0, $order->downloads()->count());
        $this->get($order->url())->assertInertia(fn (Assert $page) => $page->where('downloads', []));
    }

    public function test_paying_opens_the_downloads_and_completes_the_order(): void
    {
        Mail::fake();
        $this->enableShop();
        $order = $this->placeOrder($this->ebook(['download_limit' => 2]));

        $this->actingAsAdmin()->patch("/admin/orders/{$order->id}", ['payment_status' => 'paid'])->assertSessionHasNoErrors();
        $order->refresh();

        // Delivered the moment it's paid.
        $this->assertSame('completed', $order->status);
        $download = $order->downloads()->firstOrFail();
        $this->assertSame(2, $download->download_limit);
        Mail::assertSent(OrderUpdated::class, fn (OrderUpdated $m) => $m->hasTo('ada@example.com')
            && $m->headline() === 'Your downloads are ready'
            && str_contains($m->render(), $download->url()));

        $this->get($order->url())->assertInertia(fn (Assert $page) => $page
            ->where('downloads.0.name', 'The planner')
            ->where('downloads.0.available', true)
            ->where('downloads.0.remaining', 2));

        // Streams the private file as an attachment with its original name.
        $response = $this->get($download->url());
        $response->assertOk();
        $this->assertSame('PDF-CONTENT', $response->streamedContent());
        $this->assertStringContainsString('attachment; filename=guide.pdf', $response->headers->get('Content-Disposition'));

        $this->get($download->url())->assertOk();
        // Limit reached: back to the order page with a message.
        $this->get($download->url())->assertRedirect($order->url())->assertSessionHas('error');
        $this->assertSame(2, $download->fresh()->download_count);

        // The owner can give them a fresh start.
        $this->post("/admin/orders/{$order->id}/downloads/reset")->assertSessionHas('success');
        $this->get($download->url())->assertOk();
    }

    public function test_downloads_close_when_refunded_or_expired_and_links_cant_be_guessed(): void
    {
        $this->enableShop();
        $order = $this->placeOrder($this->ebook(['download_expiry_days' => 7]));
        $this->actingAsAdmin()->patch("/admin/orders/{$order->id}", ['payment_status' => 'paid']);
        $download = $order->downloads()->firstOrFail();
        $this->assertTrue($download->expires_at->isSameDay(now()->addDays(7)));

        $this->get('/download/'.str_repeat('a', 48))->assertNotFound();

        $this->travel(8)->days();
        $this->get($download->url())->assertRedirect($order->url());
        $this->travelBack();

        $this->get($download->url())->assertOk();
        $order->update(['payment_status' => 'refunded']);
        $this->get($download->url())->assertRedirect($order->url())->assertSessionHas('error', 'This order was refunded, so its downloads are closed.');
    }

    public function test_free_downloads_are_paid_and_ready_straight_away(): void
    {
        Mail::fake();
        $this->enableShop();
        $order = $this->placeOrder($this->ebook(['price' => 0]), ['payment_method' => null]);

        $this->assertSame('free', $order->payment_method);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('completed', $order->status);
        $this->assertSame(1, $order->downloads()->count());
        Mail::assertSent(OrderPlaced::class, fn (OrderPlaced $m) => ! $m->forOwner && str_contains($m->render(), $order->downloads()->first()->url()));
    }

    public function test_a_paid_order_also_gets_files_added_later(): void
    {
        $this->enableShop();
        $product = $this->ebook();
        $order = $this->placeOrder($product);
        $this->actingAsAdmin()->patch("/admin/orders/{$order->id}", ['payment_status' => 'paid']);

        $product->files()->create(['name' => 'Bonus chapter', 'kind' => 'link', 'url' => 'https://example.com/bonus']);

        $this->get($order->url())->assertInertia(fn (Assert $page) => $page->has('downloads', 2)->where('downloads.1.name', 'Bonus chapter'));
        $this->get(OrderDownload::query()->where('name', 'Bonus chapter')->firstOrFail()->url())->assertRedirect('https://example.com/bonus');
    }

    public function test_a_mixed_cart_still_ships_the_physical_items_only(): void
    {
        $this->enableShop();
        $zone = ShippingZone::query()->create(['name' => 'Nigeria', 'sort_order' => 0]);
        $zone->locations()->create(['type' => 'country', 'code' => 'NG']);
        $zone->methods()->create(['type' => 'flat_rate', 'title' => 'Courier', 'settings' => ['cost' => 1000, 'per_item' => 500], 'sort_order' => 0]);

        $book = Product::factory()->create(['price' => 2000]);
        $this->post('/cart', ['product_id' => $book->id, 'quantity' => 2]);
        $this->post('/cart', ['product_id' => $this->ebook()->id]);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page
            ->where('digitalOnly', false)
            ->where('hasDigital', true)
            // 1,000 + 2 shipped items × 500 (the download isn't counted).
            ->where('initialRates.0.cost', 2000));

        $this->post('/checkout', $this->buyer())->assertSessionHasErrors(['address', 'city']);
    }

    public function test_cards_and_the_pixel_template(): void
    {
        $product = $this->ebook();
        $card = $product->load(['primaryImage', 'category'])->toCard();
        $this->assertTrue($card['is_digital']);
        $this->assertSame(['PDF'], $card['formats']);

        $this->assertArrayHasKey('pixel', Themes::ALL);
        $this->assertSame('digital', Themes::ALL['pixel']['style']['product_card_style']);
        $this->assertArrayHasKey('digital', BusinessSetting::CARD_STYLES);

        BusinessSetting::current()->update(['theme' => 'pixel']);
        BusinessSetting::forgetResolved();
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('theme.key', 'pixel')
            ->where('theme.header', 'studio')
            ->where('theme.categories', 'topics')
            ->where('order', fn ($order) => collect($order)->contains('steps')));
    }
}
