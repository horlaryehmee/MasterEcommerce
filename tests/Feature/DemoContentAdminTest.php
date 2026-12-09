<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\HeroSlide;
use App\Models\HomepageSetting;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Models\SocialLink;
use App\Models\User;
use App\Support\Themes;
use Database\Seeders\EssentialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Admin → Templates → Demo content. */
class DemoContentAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(EssentialSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_templates_page_offers_the_demos_on_an_empty_site(): void
    {
        $this->get('/admin/templates')->assertOk()->assertInertia(fn ($p) => $p
            ->where('demo.current', null)
            ->where('demo.blocked', null)
            ->where('demo.options.0.key', 'general')
            ->where('demo.options.1.key', 'fashion')
            ->where('demo.options.1.template', 'Atelier'));
    }

    public function test_admin_can_load_switch_and_remove_a_demo(): void
    {
        $this->post('/admin/demo', ['niche' => 'general'])->assertRedirect('/admin/templates')->assertSessionHasNoErrors();
        $this->assertSame('Nexa Stores', BusinessSetting::current()->business_name);
        $this->assertGreaterThan(10, Product::count());
        $this->get('/admin/templates')->assertInertia(fn ($p) => $p->where('demo.current', 'general'));

        // Switching replaces the loaded demo instead of mixing the two.
        $this->post('/admin/demo', ['niche' => 'fashion'])->assertSessionHasNoErrors();
        $s = BusinessSetting::current();
        $this->assertSame('Kora Atelier', $s->business_name);
        $this->assertSame('atelier', $s->theme);
        $this->assertSame(0, Product::where('slug', 'aurora-x5-smartphone-128gb')->count());
        $this->assertTrue(Product::where('slug', 'ada-ankara-maxi-dress')->exists());
        $this->assertSame(5, Category::count());

        $logo = $s->logo_path;
        Storage::disk('public')->assertExists($logo);

        $this->delete('/admin/demo')->assertRedirect('/admin/templates')->assertSessionHasNoErrors();
        $this->assertSame(0, Product::count());
        $this->assertSame(0, ProductImage::count());
        $this->assertSame(0, Category::count());
        $this->assertSame(0, Review::count());
        $this->assertSame(0, HeroSlide::count());
        $this->assertSame(0, SocialLink::count());
        $s = BusinessSetting::current();
        $this->assertSame('My Business', $s->business_name);
        $this->assertNull($s->logo_path);
        $this->assertNull($s->whatsapp_number);
        Storage::disk('public')->assertMissing($logo);
        $this->assertNull(HomepageSetting::current()->hero_image_path);
        $this->assertSame('Welcome to our store', HomepageSetting::current()->hero_heading);
        $this->get('/')->assertOk();
    }

    public function test_switching_back_clears_the_niche_demos_pages_and_template(): void
    {
        $this->post('/admin/demo', ['niche' => 'fashion'])->assertSessionHasNoErrors();
        $this->assertSame('The Kora story', Page::where('slug', 'about')->value('title'));

        $this->post('/admin/demo', ['niche' => 'general'])->assertSessionHasNoErrors();
        $s = BusinessSetting::current();
        $this->assertSame('Nexa Stores', $s->business_name);
        $this->assertSame(Themes::DEFAULT, $s->theme);
        $this->assertSame(0, Product::where('slug', 'ada-ankara-maxi-dress')->count());
        $this->assertSame(0, Category::where('slug', 'women')->count());
        $this->assertSame('About Us', Page::where('slug', 'about')->value('title'));
        $this->assertSame('Frequently Asked Questions', Page::where('slug', 'faq')->value('title'));
        $this->assertSame(0, SocialLink::where('url', 'like', '%koraatelier%')->count());
    }

    public function test_choosing_the_loaded_demo_again_resets_it(): void
    {
        $this->post('/admin/demo', ['niche' => 'fashion']);
        $count = Product::count();
        Product::where('slug', 'ada-ankara-maxi-dress')->update(['name' => 'Edited name']);
        HomepageSetting::current()->update(['hero_heading' => 'Edited heading']);

        $this->post('/admin/demo', ['niche' => 'fashion'])->assertSessionHasNoErrors();
        $this->assertSame($count, Product::count());
        $this->assertNotSame('Edited name', Product::where('slug', 'ada-ankara-maxi-dress')->value('name'));
        $this->assertNotSame('Edited heading', HomepageSetting::current()->hero_heading);
    }

    public function test_demo_command_replaces_the_loaded_demo(): void
    {
        $this->artisan('catalog:demo', ['niche' => 'general'])->assertSuccessful();
        $this->artisan('catalog:demo', ['niche' => 'fashion'])->expectsOutputToContain('Clearing the Nexa Stores demo first')->assertSuccessful();

        $this->assertSame('Kora Atelier', BusinessSetting::current()->business_name);
        $this->assertSame(0, Product::where('slug', 'aurora-x5-smartphone-128gb')->count());
        $this->assertSame(5, Category::count());
    }

    public function test_demo_command_refuses_a_client_site(): void
    {
        BusinessSetting::current()->update(['business_name' => 'Real Client Ltd']);
        $this->artisan('catalog:demo', ['niche' => 'fashion'])->assertFailed();
        $this->assertSame(0, Product::count());
    }

    public function test_demos_are_locked_once_the_site_has_its_own_products(): void
    {
        $this->post('/admin/demo', ['niche' => 'general']);
        Product::factory()->create(['name' => 'Real Product']);

        $this->get('/admin/templates')->assertInertia(fn ($p) => $p->where('demo.blocked', fn ($r) => str_contains($r, '1 product')));

        $count = Product::count();
        $this->delete('/admin/demo')->assertSessionHasErrors('demo');
        $this->post('/admin/demo', ['niche' => 'fashion'])->assertSessionHasErrors('demo');
        $this->assertSame($count, Product::count());
        $this->assertSame('Nexa Stores', BusinessSetting::current()->business_name);
    }

    public function test_real_business_details_lock_demos_too(): void
    {
        BusinessSetting::current()->update(['business_name' => 'Real Client Ltd']);

        $this->post('/admin/demo', ['niche' => 'fashion'])->assertSessionHasErrors('demo');
        $this->assertSame(0, Product::count());
        $this->post('/admin/demo', ['niche' => 'cars'])->assertSessionHasErrors('niche');
    }

    public function test_guests_cannot_change_demo_content(): void
    {
        auth()->logout();
        $this->post('/admin/demo', ['niche' => 'general'])->assertRedirect();
        $this->assertSame(0, Product::count());
    }
}
