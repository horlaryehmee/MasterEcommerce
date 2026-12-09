<?php

namespace Tests\Feature\Admin;

use App\Models\BusinessSetting;
use App\Support\Automations;
use Database\Seeders\EssentialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Admin → Automations: what the website does by itself, and whether it works. */
class AutomationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EssentialSeeder::class);
        $this->actingAsAdmin();
    }

    protected function item(array $groups, string $key): array
    {
        return collect($groups)->flatMap(fn ($g) => $g['items'])->firstWhere('key', $key);
    }

    public function test_the_page_lists_every_automation_with_its_status(): void
    {
        BusinessSetting::current()->update(['shop_enabled' => true, 'email' => 'owner@shop.test']);
        BusinessSetting::forgetResolved();

        $this->get('/admin/automations')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/Automations')
            ->has('groups', 5) // sales boosters, order emails, alerts, scheduled tasks, website
            ->where('scheduler.state', 'never')
            ->where('mailDelivers', false)
            ->where('groups', function ($groups) {
                $groups = collect($groups)->toArray();
                $owner = $this->item($groups, 'email.owner_new_order');
                // Tests use the "array" mailer: nothing is delivered, so the owner is told to set up email.
                $this->assertSame('problem', $owner['status']);
                $this->assertStringContainsString('email to be set up', $owner['note']);
                $this->assertSame('/admin/settings?tab=email', $owner['link']);
                $this->assertSame('off', $this->item($groups, 'push')['status']);
                // No online payments: the unpaid-order task isn't needed.
                $this->assertSame('off', $this->item($groups, 'orders.cancel_unpaid')['status']);
                // Always-on upkeep waits for the scheduler.
                $this->assertSame('problem', $this->item($groups, 'stats.prune')['status']);

                return true;
            }));
    }

    public function test_order_emails_are_off_while_online_ordering_is_off(): void
    {
        BusinessSetting::current()->update(['shop_enabled' => false]);
        BusinessSetting::forgetResolved();

        $groups = Automations::all();
        $this->assertSame('off', $this->item($groups, 'email.owner_new_order')['status']);
        $this->assertSame('Online ordering is off.', $this->item($groups, 'email.owner_new_order')['note']);
    }

    public function test_scheduler_heartbeat_and_last_runs(): void
    {
        $this->assertSame('never', Automations::scheduler()['state']);

        Automations::heartbeat();
        $this->assertSame('running', Automations::scheduler()['state']);
        $this->assertSame('on', $this->item(Automations::all(), 'stats.prune')['status']);

        $this->travel(Automations::HEARTBEAT_MINUTES + 1)->minutes();
        $this->assertSame('stopped', Automations::scheduler()['state']);

        Automations::record('stats.prune', false, 'Disk full');
        $last = $this->item(Automations::all(), 'stats.prune')['last'];
        $this->assertFalse($last['ok']);
        $this->assertSame('Disk full', $last['note']);
    }

    public function test_the_scheduler_runs_the_heartbeat_every_minute(): void
    {
        Cache::forget(Automations::HEARTBEAT);
        // 10:07: only the every-minute entries are due (no command processes are started).
        $this->travelTo(now()->setTime(10, 7));
        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertSame('running', Automations::scheduler()['state']);
    }
}
