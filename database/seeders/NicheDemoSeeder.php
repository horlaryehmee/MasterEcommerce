<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\HeroSlide;
use App\Models\HomepageSetting;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SocialLink;
use App\Support\Themes;
use Database\Seeders\Concerns\ImportsDemoImages;
use Illuminate\Database\Seeder;

/**
 * Builds a complete demo store for one niche (fashion, electronics, beauty,
 * flowers) from its data file in database/seeders/demos/{niche}.php, with the
 * matching template switched on. Run it through DemoSeeder, which checks the
 * site is safe to fill first:
 *
 *   php artisan catalog:demo fashion
 *
 * Like the other demo seeders it only adds what's missing and never edits or
 * deletes the owner's own records, so running it twice is harmless.
 *
 * Images: "fashion/products/{slug}-1.webp", "-2"… are found automatically for
 * each product; any other image is named relative to demo-images/ so niches
 * can share photos with the general demo.
 */
class NicheDemoSeeder extends Seeder
{
    use ImportsDemoImages;

    public string $niche = 'fashion';

    /** The data file for a niche (see database/seeders/demos/). */
    public static function data(string $niche): array
    {
        return require database_path("seeders/demos/{$niche}.php");
    }

    public function run(): void
    {
        $d = static::data($this->niche);

        $this->business($d);
        $this->settings($d);
        $this->categories($d);
        $this->products($d);
        $this->homepage($d);
        $this->slides($d);
    }

    protected function business(array $d): void
    {
        $s = BusinessSetting::current();
        // Only fill a fresh (default) profile; never overwrite edited details.
        if ($s->business_name !== 'My Business') {
            return;
        }

        Page::query()->where('slug', 'about')->whereNull('extras')->update(['extras' => json_encode(['stats' => $d['about_stats']])]);

        foreach ($d['pages'] ?? [] as $slug => $content) {
            Page::query()->where('slug', $slug)->first()?->update($content);
        }

        $b = $d['business'];
        $s->update([
            ...collect($b)->except(['logo', 'favicon'])->all(),
            'copyright_text' => '© {year} '.$b['business_name'].'. All rights reserved.',
            'logo_path' => $s->logo_path ?: $this->importImage($b['logo'], 'branding'),
            'favicon_path' => $s->favicon_path ?: $this->importImage($b['favicon'], 'branding', 'png'),
        ]);

        // The niche's template with its colours and fonts (only on a fresh site).
        Themes::apply($s->refresh(), $d['template'], true);
    }

    protected function settings(array $d): void
    {
        $s = BusinessSetting::current();
        $s->update(array_filter([
            'whatsapp_number' => $s->whatsapp_number ? null : '2348000000000', // fictional number
            'whatsapp_general_message' => $s->whatsapp_general_message ?: BusinessSetting::DEFAULT_GENERAL_MESSAGE,
            'whatsapp_product_message' => $s->whatsapp_product_message ?: BusinessSetting::DEFAULT_PRODUCT_MESSAGE,
            'seo_title' => $s->seo_title ? null : $d['seo']['title'],
            'seo_description' => $s->seo_description ? null : $d['seo']['description'],
            'og_image_path' => $s->og_image_path ? null : $this->importImage($d['seo']['image'], 'banners', 'jpg'),
        ]));

        $order = 0;
        foreach ($d['social'] as $platform => $url) {
            SocialLink::query()->firstOrCreate(['platform' => $platform], ['url' => $url, 'sort_order' => $order++]);
        }
    }

    protected function categories(array $d): void
    {
        $order = 1;
        foreach ($d['categories'] as $slug => $c) {
            if (Category::query()->where('slug', $slug)->exists()) {
                $order++;

                continue;
            }
            Category::query()->create([
                'slug' => $slug,
                'name' => $c['name'],
                'description' => $c['description'],
                'image_path' => $this->importImage($c['image'], 'categories'),
                'sort_order' => $order++,
                'is_published' => true,
                'is_featured' => $c['featured'] ?? true,
                'seo_title' => $c['name'].' — Shop Online',
                'seo_description' => $c['description'],
            ]);
        }
    }

    protected function products(array $d): void
    {
        $categories = Category::query()->pluck('id', 'slug');

        foreach ($d['products'] as $slug => $p) {
            if (Product::query()->where('slug', $slug)->exists()) {
                continue;
            }
            $at = now()->subDays($p['days'])->setTime(10, 0);
            $product = new Product([
                'name' => $p['name'],
                'slug' => $slug,
                'short_description' => $p['short'],
                'description' => $p['description'],
                'price' => $p['price'],
                'compare_at_price' => $p['compare'] ?? null,
                'category_id' => $categories[$p['category']] ?? null,
                'availability' => $p['availability'] ?? 'in_stock',
                'is_featured' => $p['featured'] ?? false,
                'is_new_arrival' => $p['new'] ?? false,
                'status' => Product::STATUS_PUBLISHED,
                'published_at' => $at,
                'seo_title' => $p['name'],
                'seo_description' => $p['short'],
            ]);
            $product->created_at = $at;
            $product->updated_at = $at;
            $product->save();

            $imageIds = [];
            foreach ($this->productImages($d['key'], $slug, $p) as $i => $file) {
                if ($path = $this->importImage($file, 'products')) {
                    $imageIds[$i] = $product->images()->create([
                        'path' => $path, 'alt' => $p['name'], 'sort_order' => $i, 'is_primary' => $i === 0,
                    ])->id;
                }
            }

            if (! empty($p['options'])) {
                $this->variants($product, $p, $imageIds, $d['sku']);
            }

            foreach ($p['reviews'] ?? [] as $review) {
                DemoReviewSeeder::make($product, $review, 'approved');
            }
            if ($waiting = $p['waiting'] ?? null) {
                DemoReviewSeeder::make($product, $waiting, 'pending');
            }
        }
    }

    /** @return list<string> image paths relative to demo-images/ */
    protected function productImages(string $niche, string $slug, array $p): array
    {
        if (isset($p['images'])) {
            return $p['images'];
        }
        $files = glob(database_path("seeders/demo-images/{$niche}/products/{$slug}-*.webp")) ?: [];
        sort($files, SORT_NATURAL);

        return array_map(fn ($f) => "{$niche}/products/".basename($f), $files);
    }

    /**
     * Every combination of the product's options, priced from the base price
     * plus any per-value extra ("XL" => 2000), with sold-out combinations and
     * per-value photos ("Sand" => 2nd image) as listed in the data file.
     */
    protected function variants(Product $product, array $p, array $imageIds, string $skuPrefix): void
    {
        $options = [];
        foreach ($p['options'] as $name => $values) {
            $options[] = ['name' => $name, 'values' => array_map(
                fn ($k, $v) => is_int($k) ? ['label' => $v, 'color' => null] : ['label' => $k, 'color' => $v],
                array_keys($values), $values,
            )];
        }
        $product->forceFill(['options' => $options, 'has_variants' => true])->save();

        $combos = [[]];
        foreach ($options as $o) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($o['values'] as $v) {
                    $next[] = [...$combo, $v['label']];
                }
            }
            $combos = $next;
        }

        $rules = $p['variants'] ?? [];
        foreach ($combos as $i => $values) {
            $extra = array_sum(array_map(fn ($v) => $rules['add'][$v] ?? 0, $values));
            $image = collect($values)->map(fn ($v) => $rules['images'][$v] ?? null)->filter(fn ($x) => $x !== null)->first();
            $label = implode(' / ', $values);

            $product->variants()->save(new ProductVariant([
                'option1' => $values[0] ?? null,
                'option2' => $values[1] ?? null,
                'option3' => $values[2] ?? null,
                'price' => $p['price'] + $extra,
                'compare_at_price' => isset($p['compare']) ? $p['compare'] + $extra : null,
                'sku' => strtoupper($skuPrefix.'-'.substr(preg_replace('/[^a-z0-9]/i', '', $p['name']), 0, 6).'-'.implode('-', array_map(fn ($v) => preg_replace('/[^a-z0-9]/i', '', $v), $values))),
                'availability' => in_array($label, $rules['out'] ?? [], true) ? 'out_of_stock' : 'in_stock',
                'product_image_id' => $image !== null ? ($imageIds[$image] ?? null) : null,
                'is_enabled' => true,
                'sort_order' => $i,
            ]));
        }

        $product->syncFromVariants();
    }

    protected function homepage(array $d): void
    {
        $home = HomepageSetting::current();
        // Only populate a homepage that hasn't been customised (no hero image yet).
        if ($home->hero_image_path) {
            return;
        }

        $h = $d['homepage'];
        foreach (['hero_image_path', 'promo_image_path', 'about_image_path'] as $field) {
            if (isset($h[$field])) {
                $h[$field] = $this->importImage($h[$field], 'banners');
            }
        }
        // The demo offer runs for two weeks from installation (the banner shows a countdown).
        $home->update([...$h, 'promo_ends_at' => now()->addDays(14)->endOfDay()]);
    }

    protected function slides(array $d): void
    {
        // Never touch slides that already exist.
        if (HeroSlide::query()->exists() || empty($d['slides'])) {
            return;
        }

        foreach ($d['slides'] as $order => $s) {
            $desktop = $this->importImage($s['desktop'], 'banners');
            if (! $desktop) {
                continue;
            }
            HeroSlide::query()->create([
                'desktop_image_path' => $desktop,
                'mobile_image_path' => isset($s['mobile']) ? $this->importImage($s['mobile'], 'banners') : null,
                'content_mode' => 'text',
                'sort_order' => $order,
                'is_active' => true,
                ...collect($s)->except(['desktop', 'mobile'])->all(),
            ]);
        }

        HomepageSetting::current()->update([
            'hero_type_desktop' => 'slider',
            'hero_type_mobile' => 'slider',
            'hero_width' => 'full',
            'hero_desktop_height' => 'standard',
            'hero_mobile_height' => 'portrait',
        ]);
    }
}
