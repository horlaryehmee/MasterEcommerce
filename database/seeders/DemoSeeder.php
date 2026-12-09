<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Populates a demo website: the mixed "Nexa Stores" demo, or a store for one
 * niche with its matching template (see NICHES and database/seeders/demos/).
 *
 *   php artisan catalog:demo            (mixed store)
 *   php artisan catalog:demo fashion    (or electronics, beauty, flowers)
 *
 * Safety rules:
 *  - Refuses to run if the database already contains a client's own products,
 *    categories or business details.
 *  - Every demo seeder only creates records that are missing; it never updates
 *    or deletes existing records, so running it twice is harmless.
 *  - In production it asks for confirmation (or set DEMO_SEED_ALLOW_PRODUCTION=true).
 */
class DemoSeeder extends Seeder
{
    /** Set by the setup wizard when the owner ticks "Add demo products" (that is the confirmation). */
    public static bool $confirmed = false;

    /** Demo to load: "general" (Nexa Stores) or a niche from NICHES. */
    public static string $niche = 'general';

    /** key => [label, demo business name]. Niche data lives in database/seeders/demos/{key}.php. */
    public const NICHES = [
        'general' => ['Mixed store (electronics, fashion, home & beauty)', DemoBusinessSeeder::NAME],
        'fashion' => ['Fashion & clothing (Atelier template)', 'Kora Atelier'],
        'electronics' => ['Electronics & gadgets (Volt template)', 'Voltix Gadgets'],
        'beauty' => ['Hair & beauty (Glow template)', 'Luxe Glow Beauty'],
        'flowers' => ['Flowers, cakes & gifts (Bloom template)', 'Petal & Crumb'],
    ];

    public function run(): void
    {
        if (app()->isProduction() && ! env('DEMO_SEED_ALLOW_PRODUCTION') && ! static::$confirmed) {
            if (! $this->command?->confirm('You are in PRODUCTION. Load the '.self::NICHES[$this->niche()][1].' demo content?', false)) {
                $this->command?->warn('Demo seeding cancelled.');

                return;
            }
        }

        if ($reason = $this->clientDataReason()) {
            $this->command?->error('Demo content was NOT loaded: '.$reason);
            $this->command?->line('The demo seeder never touches a real client\'s website.');

            return;
        }

        $this->call(EssentialSeeder::class);

        if ($this->niche() !== 'general') {
            $seeder = $this->resolve(NicheDemoSeeder::class);
            $seeder->niche = $this->niche();
            $seeder->__invoke();
            $this->call(DemoAdminSeeder::class);
            $this->command?->info(self::NICHES[$this->niche()][1].' demo content is ready.');

            return;
        }

        $this->call([
            DemoBusinessSeeder::class,
            DemoSettingsSeeder::class,
            DemoCategorySeeder::class,
            DemoProductSeeder::class,
            DemoReviewSeeder::class,
            DemoHomepageSeeder::class,
            DemoHeroSlideSeeder::class,
            DemoAdminSeeder::class,
        ]);

        $this->command?->info(DemoBusinessSeeder::NAME.' demo content is ready.');
    }

    /** key => label for the demos that can be loaded (each niche needs its data file). */
    public static function available(): array
    {
        return collect(self::NICHES)
            ->filter(fn ($n, $key) => $key === 'general' || is_file(database_path("seeders/demos/{$key}.php")))
            ->map(fn ($n) => $n[0])->all();
    }

    protected function niche(): string
    {
        return isset(static::available()[static::$niche]) ? static::$niche : 'general';
    }

    /** Why this database looks like a real client's site (null if it's empty or demo-only). */
    public static function clientDataReason(): ?string
    {
        // Anything from any demo is fine (a demo can be loaded over another one).
        $products = [...array_keys(DemoProductSeeder::products()), ...array_keys(DemoDigitalSeeder::products())];
        $categories = [...array_keys(DemoCategorySeeder::categories()), ...array_keys(DemoDigitalSeeder::CATEGORIES)];
        foreach (array_keys(static::available()) as $key) {
            if ($key !== 'general') {
                $data = NicheDemoSeeder::data($key);
                array_push($products, ...array_keys($data['products']));
                array_push($categories, ...array_keys($data['categories']));
            }
        }

        $foreignProducts = Product::query()->whereNotIn('slug', $products)->count();
        if ($foreignProducts > 0) {
            return "found {$foreignProducts} product(s) that are not part of the demo.";
        }

        $foreignCategories = Category::query()->whereNotIn('slug', $categories)->count();
        if ($foreignCategories > 0) {
            return "found {$foreignCategories} category(ies) that are not part of the demo.";
        }

        $name = BusinessSetting::query()->value('business_name');
        if ($name !== null && ! in_array($name, ['My Business', ...array_column(self::NICHES, 1)], true)) {
            return "the business name is already set to \"{$name}\".";
        }

        return null;
    }
}
