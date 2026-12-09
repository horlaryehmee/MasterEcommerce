<?php

namespace Tests\Feature\Admin;

use App\Models\HomepageSetting;
use Database\Seeders\EssentialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Website Content → Phone view: homepage parts hidden on phones only. */
class PhoneViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EssentialSeeder::class);
        $this->actingAsAdmin();
    }

    public function test_everything_shows_on_phones_by_default(): void
    {
        $this->get('/admin/content?tab=mobile')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('home.mobile_hidden', [])
            ->has('mobileParts', count(HomepageSetting::MOBILE_PARTS)));

        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('store.mobile_hidden', []));
    }

    public function test_hidden_parts_are_saved_and_reach_the_storefront(): void
    {
        $this->put('/admin/content/mobile', ['mobile_hidden' => ['hero_description', 'subheadings', 'marquee', 'marquee']])
            ->assertSessionHasNoErrors();

        $this->assertSame(['hero_description', 'subheadings', 'marquee'], HomepageSetting::current()->mobile_hidden);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('store.mobile_hidden', ['hero_description', 'subheadings', 'marquee']));

        // Turning everything back on.
        $this->put('/admin/content/mobile', ['mobile_hidden' => []])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('store.mobile_hidden', []));
    }

    public function test_unknown_parts_are_rejected(): void
    {
        $this->put('/admin/content/mobile', ['mobile_hidden' => ['footer_links']])->assertSessionHasErrors('mobile_hidden.0');
        $this->assertSame([], HomepageSetting::current()->mobileHidden());
    }
}
