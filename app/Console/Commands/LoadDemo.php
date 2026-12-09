<?php

namespace App\Console\Commands;

use App\Support\DemoContent;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/**
 * Load a demo store: the mixed demo or one for a niche, with its template.
 * A demo that's already loaded is cleared first, so demos never mix.
 */
class LoadDemo extends Command
{
    protected $signature = 'catalog:demo {niche? : general, fashion, electronics, beauty or flowers}';

    protected $description = 'Load demo content (mixed store, or a fashion, electronics, beauty or flowers store), replacing any demo already loaded';

    public function handle(): int
    {
        $niche = $this->argument('niche') ?? ($this->input->isInteractive()
            ? $this->choice('Which demo?', DemoSeeder::available(), 'general')
            : 'general');

        if (! isset(DemoSeeder::available()[$niche])) {
            $this->error("Unknown demo \"{$niche}\". Choose one of: ".implode(', ', array_keys(DemoSeeder::available())).'.');

            return self::FAILURE;
        }

        // Never touch a real client's website.
        if ($reason = DemoContent::blockedReason()) {
            $this->error('Demo content was NOT loaded: '.$reason);
            $this->line('The demo seeder never touches a real client\'s website.');

            return self::FAILURE;
        }

        $name = DemoSeeder::NICHES[$niche][1];
        if (app()->isProduction() && ! env('DEMO_SEED_ALLOW_PRODUCTION') && ! $this->confirm("You are in PRODUCTION. Load the {$name} demo content?", false)) {
            $this->warn('Demo seeding cancelled.');

            return self::SUCCESS;
        }

        if ($current = DemoContent::current()) {
            $this->line('Clearing the '.DemoSeeder::NICHES[$current][1].' demo first…');
        }
        DemoContent::replace($niche);
        $this->info("{$name} demo content is ready.");

        return self::SUCCESS;
    }
}
