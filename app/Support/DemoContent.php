<?php

namespace App\Support;

use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\HeroSlide;
use App\Models\HomepageSetting;
use App\Models\Page;
use App\Models\Product;
use App\Models\SocialLink;
use App\Services\DigitalFiles;
use App\Services\ImageStorage;
use Database\Seeders\DefaultPageContent;
use Database\Seeders\DemoSeeder;
use Database\Seeders\NicheDemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Templates → Demo content: load a demo store, or remove it again
 * before adding real products. Both only work while the site holds nothing
 * but demo content (DemoSeeder::clientDataReason), so a real client's
 * products, categories, homepage and business details are never touched.
 */
class DemoContent
{
    /** Fictional WhatsApp number every demo uses. */
    protected const DEMO_WHATSAPP = '2348000000000';

    /** Why demo content can't be loaded or removed here (null when it can). */
    public static function blockedReason(): ?string
    {
        return DemoSeeder::clientDataReason();
    }

    /** The demo that's loaded (key from DemoSeeder::NICHES), or null. */
    public static function current(): ?string
    {
        $name = BusinessSetting::current()->business_name;
        foreach (DemoSeeder::NICHES as $key => [, $demoName]) {
            if ($name === $demoName) {
                return $key;
            }
        }

        return Product::query()->exists() || Category::query()->exists() ? 'general' : null;
    }

    /**
     * Swap in a demo: clear whatever demo is loaded (so two demos never mix and
     * the same one comes back fresh), then import the chosen one with its
     * template. Call only when blockedReason() is null.
     */
    public static function replace(string $niche): void
    {
        if (self::current() !== null) {
            self::remove();
        }
        self::load($niche);

        // Niche demos switch on their own template; the mixed demo uses the default one.
        if ($niche === 'general') {
            Themes::apply(BusinessSetting::current(), Themes::DEFAULT, true);
            self::forgetSettings();
        }
    }

    public static function load(string $niche): void
    {
        @set_time_limit(300);
        DemoSeeder::$confirmed = true;
        DemoSeeder::$niche = $niche;
        try {
            Artisan::call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        } finally {
            DemoSeeder::$confirmed = false;
            DemoSeeder::$niche = 'general';
        }
        self::forgetSettings();
    }

    /**
     * Delete every demo product, category, review and slide (with their
     * images and files), reset the homepage, and clear the business details
     * the demo filled in. Call only when blockedReason() is null.
     */
    public static function remove(): void
    {
        $images = app(ImageStorage::class);
        $files = [];

        DB::transaction(function () use (&$files) {
            foreach (Product::query()->with(['images', 'files'])->get() as $product) {
                array_push($files, ...$product->images->pluck('path'));
                foreach ($product->files->whereNotNull('path') as $f) {
                    $files[] = ['digital', $f->path];
                }
                $product->delete(); // variants, images and reviews go with it
            }
            foreach (Category::query()->get() as $category) {
                $files[] = $category->image_path;
                $category->delete();
            }
            foreach (HeroSlide::query()->get() as $slide) {
                array_push($files, $slide->desktop_image_path, $slide->mobile_image_path);
                $slide->delete();
            }

            // Homepage back to the fresh-install defaults.
            $home = HomepageSetting::query()->first();
            if ($home) {
                array_push($files, $home->hero_image_path, $home->promo_image_path, $home->about_image_path);
                $home->delete();
            }

            $s = BusinessSetting::current();
            if (in_array($s->business_name, array_column(DemoSeeder::NICHES, 1), true)) {
                array_push($files, $s->logo_path, $s->favicon_path, $s->og_image_path);
                $s->update([
                    'business_name' => 'My Business',
                    'business_description' => null, 'email' => null, 'phone' => null, 'address' => null,
                    'opening_hours' => null, 'footer_description' => null, 'copyright_text' => null,
                    'logo_path' => null, 'favicon_path' => null, 'og_image_path' => null,
                    'seo_title' => null, 'seo_description' => null,
                ]);
            }
            if ($s->whatsapp_number === self::DEMO_WHATSAPP) {
                $s->update(['whatsapp_number' => null]);
            }
            SocialLink::query()->where('url', 'like', '%.example%')->orWhere('url', 'like', '%_example%')->delete();
            Page::query()->where('slug', 'about')->update(['extras' => null]);
            self::resetDemoPages();
        });

        // Files only after the database rows are gone.
        foreach (array_filter($files) as $file) {
            is_array($file) ? app(DigitalFiles::class)->delete($file[1]) : $images->delete($file);
        }
        self::forgetSettings();
        HomepageSetting::current();
    }

    /** Pages a demo wrote (About, FAQ…) go back to the default text, unless the owner has edited them since. */
    protected static function resetDemoPages(): void
    {
        foreach (array_keys(DemoSeeder::available()) as $key) {
            if ($key === 'general') {
                continue;
            }
            foreach (NicheDemoSeeder::data($key)['pages'] ?? [] as $slug => $content) {
                $page = Page::query()->where('slug', $slug)->first();
                if (! $page || $page->title !== $content['title']) {
                    continue;
                }
                $page->update([
                    'title' => Page::DEFAULTS[$slug] ?? $page->title,
                    'content' => DefaultPageContent::for($slug),
                    'faq_items' => $slug === 'faq' ? DefaultPageContent::faqItems() : $page->faq_items,
                    'seo_title' => null,
                    'seo_description' => null,
                ]);
            }
        }
    }

    protected static function forgetSettings(): void
    {
        BusinessSetting::forgetResolved();
        HomepageSetting::forgetResolved();
        cache()->forget('settings.business');
        cache()->forget('settings.homepage');
        StorefrontCache::flush();
    }
}
