<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\HomepageSetting;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\HeroSlide;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use App\Support\Themes;
use Database\Seeders\DemoReviewSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\EssentialSeeder;
use Database\Seeders\NicheDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_essential_seeder_is_repeatable_and_never_overwrites(): void
    {
        $this->seed(EssentialSeeder::class);
        Page::where('slug', 'about')->update(['title' => 'Our Story']);
        $this->seed(EssentialSeeder::class);

        $this->assertSame(6, Page::count());
        $this->assertSame('Our Story', Page::where('slug', 'about')->value('title'));
        $this->assertSame(1, BusinessSetting::count());
        $this->assertSame(1, HomepageSetting::count());
    }

    public function test_demo_seeder_builds_a_complete_site_and_is_repeatable(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame('Nexa Stores', BusinessSetting::current()->business_name);
        $this->assertSame(8, Category::count());
        $this->assertGreaterThanOrEqual(16, Product::count());
        $this->assertSame(Product::count(), Product::has('primaryImage')->count());
        $this->assertSame(1, User::count());
        Storage::disk('public')->assertExists(BusinessSetting::current()->logo_path);
        $this->assertNotNull(HomepageSetting::current()->hero_image_path);
        // Scrolling text strip under the hero.
        $this->assertTrue((bool) HomepageSetting::current()->marquee_enabled);
        $this->assertCount(5, HomepageSetting::current()->marquee_items);

        // Reviews: every review's product exists, ratings are cached, and the homepage section shows.
        $expected = count(array_merge(...array_values(DemoReviewSeeder::reviews())));
        $this->assertSame($expected, Review::approved()->count());
        $this->assertSame(count(DemoReviewSeeder::waiting()), Review::where('status', 'pending')->count());
        $this->assertSame($expected, (int) Product::sum('reviews_count'));

        $counts = [Product::count(), ProductImage::count(), Category::count(), User::count(), Review::count()];
        $this->seed(DemoSeeder::class);
        $this->assertSame($counts, [Product::count(), ProductImage::count(), Category::count(), User::count(), Review::count()]);

        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->has('reviews.items'));
    }

    /** One case per niche data file (database/seeders/demos/*.php). */
    public static function niches(): array
    {
        $files = glob(__DIR__.'/../../database/seeders/demos/*.php');

        return collect($files)->mapWithKeys(fn ($f) => [basename($f, '.php') => [basename($f, '.php')]])->all();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('niches')]
    public function test_niche_demo_builds_a_complete_store_with_its_template(string $niche): void
    {
        $this->assertArrayHasKey($niche, DemoSeeder::NICHES);
        $data = NicheDemoSeeder::data($niche);

        DemoSeeder::$niche = $niche;
        try {
            $this->seed(DemoSeeder::class);
            $counts = [Product::count(), ProductVariant::count(), ProductImage::count(), Category::count(), Review::count()];
            $this->seed(DemoSeeder::class); // repeatable
            $this->assertSame($counts, [Product::count(), ProductVariant::count(), ProductImage::count(), Category::count(), Review::count()], $niche);
        } finally {
            DemoSeeder::$niche = 'general';
        }

        $s = BusinessSetting::current();
        $this->assertSame(DemoSeeder::NICHES[$niche][1], $s->business_name, $niche);
        $this->assertSame($data['business']['business_name'], $s->business_name, $niche);
        $this->assertSame($data['template'], $s->theme, $niche);
        $this->assertSame(Themes::ALL[$data['template']]['style']['primary_color'], $s->primary_color, $niche);
        $this->assertSame(count($data['categories']), Category::count(), $niche);
        $this->assertSame(count($data['products']), Product::count(), $niche);
        $this->assertSame(0, Product::whereNull('category_id')->count(), "{$niche}: product with an unknown category");

        // Variations: one variant per combination, prices in step with the variants.
        foreach ($data['products'] as $slug => $p) {
            $product = Product::where('slug', $slug)->first();
            $expected = empty($p['options']) ? 0 : array_product(array_map('count', $p['options']));
            $this->assertSame($expected, $product->variants()->count(), "{$niche}: {$slug}");
            $this->assertSame($expected > 0, $product->has_variants, "{$niche}: {$slug}");
            foreach ($p['variants']['out'] ?? [] as $label) {
                $this->assertTrue($product->variants->contains(fn ($v) => $v->label() === $label && $v->availability === 'out_of_stock'), "{$niche}: {$slug} {$label}");
            }
        }

        $reviews = collect($data['products'])->sum(fn ($p) => count($p['reviews'] ?? []));
        $this->assertSame($reviews, Review::approved()->count(), $niche);
        $this->assertSame(count($data['slides']), HeroSlide::count(), $niche);
        $this->assertCount(count($data['homepage']['marquee_items']), HomepageSetting::current()->marquee_items);

        $this->get('/')->assertOk();
        $this->get('/products/'.array_key_first($data['products']))->assertOk();
    }

    public function test_every_bundled_niche_image_exists(): void
    {
        foreach (array_diff(array_keys(DemoSeeder::available()), ['general']) as $niche) {
            $data = NicheDemoSeeder::data($niche);
            $files = [
                $data['business']['logo'], $data['business']['favicon'], $data['seo']['image'],
                ...array_column($data['categories'], 'image'),
                ...array_values(array_intersect_key($data['homepage'], array_flip(['hero_image_path', 'promo_image_path', 'about_image_path']))),
                ...array_merge(...array_map(fn ($s) => array_values(array_intersect_key($s, array_flip(['desktop', 'mobile']))), $data['slides'])),
            ];
            foreach ($data['products'] as $slug => $p) {
                $own = glob(database_path("seeders/demo-images/{$niche}/products/{$slug}-*.webp"));
                $this->assertTrue(isset($p['images']) || $own, "{$niche}: no photo for {$slug}");
                array_push($files, ...($p['images'] ?? []));
            }
            foreach ($files as $file) {
                $this->assertFileExists(database_path('seeders/demo-images/'.$file), $niche);
            }
        }
    }

    public function test_demo_command_rejects_an_unknown_niche(): void
    {
        $this->artisan('catalog:demo', ['niche' => 'cars'])->assertFailed();
        $this->assertSame(0, Product::count());
    }

    public function test_demo_seeder_refuses_to_touch_a_client_site(): void
    {
        $this->seed(EssentialSeeder::class);
        BusinessSetting::current()->update(['business_name' => 'Real Client Ltd']);
        Product::factory()->create(['name' => 'Client Product']);

        $this->seed(DemoSeeder::class);

        $this->assertSame('Real Client Ltd', BusinessSetting::query()->value('business_name'));
        $this->assertSame(1, Product::count());
        $this->assertSame(0, User::count());
    }
}
