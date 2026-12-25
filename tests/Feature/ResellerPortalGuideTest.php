<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Support\ResellerPortalGuide;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The video guide inside the reseller portal (owner request 2026-11-09): a one-minute overview offered in a
 * welcome pop-up the first time a reseller signs in, and a Guide button in every page's header that plays that
 * page's steps.
 */
class ResellerPortalGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_reseller_gets_the_welcome_pop_up_and_the_player(): void
    {
        [$reseller, $host] = $this->portal('guide-new.example.test');

        $html = $this->actingAs($reseller, 'customer')->get("http://{$host}/portal/dashboard")->assertOk()->getContent();

        $this->assertStringContainsString('<div class="rg-modal" data-rg-welcome', $html);
        $this->assertStringContainsString(__('Welcome, :name!', ['name' => 'Tab']), $html);
        $this->assertStringContainsString('data-rg-player', $html);
        $this->assertStringContainsString('data-rg-open="dashboard"', $html);
    }

    public function test_a_reseller_who_answered_the_pop_up_only_gets_the_guide_buttons(): void
    {
        [$reseller, $host] = $this->portal('guide-seen.example.test');
        $reseller->forceFill(['reseller_guide_seen_at' => now()])->save();

        $html = $this->actingAs($reseller->fresh(), 'customer')->get("http://{$host}/portal/dashboard")->assertOk()->getContent();

        $this->assertStringNotContainsString('<div class="rg-modal" data-rg-welcome', $html);
        $this->assertStringContainsString('data-rg-player', $html);
        $this->assertStringContainsString('data-rg-open="dashboard"', $html);
    }

    public function test_answering_the_pop_up_is_remembered_on_the_account(): void
    {
        [$reseller, $host] = $this->portal('guide-remember.example.test');
        $this->assertNull($reseller->reseller_guide_seen_at);

        $this->actingAs($reseller, 'customer')->postJson("http://{$host}/portal/guide-seen")->assertOk()->assertJson(['ok' => true]);

        $first = $reseller->fresh()->reseller_guide_seen_at;
        $this->assertNotNull($first);

        $this->travel(2)->hours();
        $this->actingAs($reseller, 'customer')->postJson("http://{$host}/portal/guide-seen")->assertOk();
        $this->assertTrue($reseller->fresh()->reseller_guide_seen_at->equalTo($first), 'The first answer stays the recorded one.');
    }

    public function test_a_guest_cannot_record_it(): void
    {
        [, $host] = $this->portal('guide-guest.example.test');

        $this->postJson("http://{$host}/portal/guide-seen")->assertUnauthorized();
    }

    public function test_a_pending_applicant_gets_neither_the_pop_up_nor_the_buttons(): void
    {
        [$reseller, $host] = $this->portal('guide-pending.example.test');
        $reseller->forceFill(['reseller_status' => 'pending'])->save();

        $html = $this->actingAs($reseller->fresh(), 'customer')->get("http://{$host}/portal/dashboard")->getContent();

        $this->assertStringNotContainsString('data-rg-root', $html);
        $this->assertStringNotContainsString('data-rg-open', $html);
    }

    public function test_every_portal_page_has_its_guide_button(): void
    {
        [$reseller, $host] = $this->portal('guide-pages.example.test');
        $reseller->forceFill(['reseller_guide_seen_at' => now()])->save();
        $this->actingAs($reseller->fresh(), 'customer');

        foreach ([
            'dashboard' => 'dashboard', 'my-store' => 'my-store', 'products' => 'products', 'create-order' => 'create-order',
            'orders' => 'orders', 'fraud-checker' => 'fraud', 'payout-accounts' => 'payout', 'profile' => 'profile',
            'earnings' => 'earnings', 'statement' => 'earnings', 'vouchers' => 'earnings', 'withdrawals' => 'withdrawals',
        ] as $path => $key) {
            $this->get("http://{$host}/portal/{$path}")->assertOk()->assertSee('data-rg-open="'.$key.'"', false);
        }
    }

    public function test_the_overview_stays_under_a_minute_and_every_step_lights_something_on_a_real_screen(): void
    {
        [$reseller, $host] = $this->portal('guide-steps.example.test');
        $this->actingAs($reseller, 'customer');

        $steps = ResellerPortalGuide::steps();
        $overview = array_filter($steps, fn (array $step): bool => $step['overview']);

        $this->assertLessThanOrEqual(60, count($overview) * ResellerPortalGuide::OVERVIEW_STEP_MS / 1000, 'The overview video must fit in one minute.');

        foreach (ResellerPortalGuide::pageKeys() as $page) {
            $this->assertNotEmpty(array_filter($steps, fn (array $step): bool => in_array($page, $step['pages'], true)), "Page {$page} needs at least one step.");
        }

        $scenes = $this->scenes($host);

        foreach ($steps as $step) {
            $this->assertArrayHasKey($step['scene'], $scenes, "Scene {$step['scene']} is missing.");

            // "#a,#b": every listed element must exist on that screen.
            foreach (explode(',', $step['target']) as $target) {
                $this->assertStringContainsString('id="'.ltrim(trim($target), '#').'"', $scenes[$step['scene']], "Target {$target} is missing on screen {$step['scene']}.");
            }

            // Every group a step switches ("show:a") must have something to switch on that screen.
            foreach (array_filter([$step['act'], $step['pre']]) as $spec) {
                foreach (explode('+', $spec) as $one) {
                    if (str_starts_with($one, 'show:')) {
                        $group = substr($one, 5);
                        $this->assertMatchesRegularExpression('/data-rg-show="[^"]*\b'.preg_quote($group, '/').'\b/', $scenes[$step['scene']], "Nothing is shown by {$one} on screen {$step['scene']}.");
                    }
                }
            }

            $this->assertNotSame('', $step['title']);
            $this->assertNotSame('', $step['text']);
        }
    }

    public function test_the_screens_are_the_portals_own_markup_with_example_data_only(): void
    {
        [$reseller, $host] = $this->portal('guide-real.example.test');
        $reseller->forceFill(['business_name' => 'Secret Store Name'])->save();
        $this->actingAs($reseller->fresh(), 'customer');

        // The pages stay light: the screens are fetched when the player opens, not printed into every page.
        $this->get("http://{$host}/portal/dashboard")->assertOk()->assertDontSee('<template data-rg-scene', false)->assertSee('data-rg-frame', false);

        $html = $this->get("http://{$host}/portal/guide-scenes")->assertOk()->getContent();

        // The portal's own classes (Filament page, top bar, phone tab bar), not a hand-drawn imitation.
        foreach (['fi-page', 'fi-topbar', 'reseller-bottom-nav', 'fi-section', 'fi-btn'] as $class) {
            $this->assertStringContainsString($class, $html);
        }

        $this->assertStringNotContainsString('Secret Store Name', $html, 'The screens show example data, never the reseller\'s own.');
        $this->assertStringNotContainsString('secret-password', $html);
        $this->assertStringNotContainsString('rg-top', $html, 'The old drawn screens are gone.');
    }

    public function test_the_screens_need_an_approved_reseller(): void
    {
        [$reseller, $host] = $this->portal('guide-gate.example.test');

        $this->get("http://{$host}/portal/guide-scenes")->assertRedirect();

        $reseller->forceFill(['reseller_status' => 'pending'])->save();
        $this->actingAs($reseller->fresh(), 'customer')->get("http://{$host}/portal/guide-scenes")->assertForbidden();
    }

    public function test_every_part_of_the_guide_runs_for_three_seconds(): void
    {
        // Owner request 2026-11-07: 5 s per step in a page guide was too slow; every part now shows for 3 seconds.
        $this->assertSame(3000, ResellerPortalGuide::PAGE_STEP_MS);
        $this->assertSame(3000, ResellerPortalGuide::OVERVIEW_STEP_MS);

        [$reseller, $host] = $this->portal('guide-speed.example.test');
        $html = $this->actingAs($reseller, 'customer')->get("http://{$host}/portal/dashboard")->getContent();

        // The player reads its timings from the page's JSON config.
        $this->assertStringContainsString('"dur":{"overview":3000,"page":3000}', $html);
    }

    public function test_the_products_guide_teaches_arranging_pricing_photos_and_sharing(): void
    {
        [$reseller, $host] = $this->portal('guide-products.example.test');
        $this->actingAs($reseller, 'customer');

        $ids = array_column(array_filter(ResellerPortalGuide::steps(), fn (array $step): bool => in_array('products', $step['pages'], true)), 'id');

        foreach (['products-find', 'products-on', 'products-many', 'products-open', 'products-price', 'products-percent', 'products-photos', 'products-share'] as $id) {
            $this->assertContains($id, $ids, "The products guide needs the {$id} step.");
        }

        // The extra steps belong to the page guide; the one-minute overview keeps only the switch step.
        $overview = array_column(array_filter(ResellerPortalGuide::steps(), fn (array $step): bool => $step['overview'] && in_array('products', $step['pages'], true)), 'id');
        $this->assertSame(['products-on'], array_values($overview));

        $scenes = $this->scenes($host);
        $this->assertArrayHasKey('products-bulk', $scenes);

        foreach (['id="rg-search"', 'id="rg-photos"', 'id="rg-chips"', 'id="rg-price"', 'id="rg-wa"', 'id="rg-copy"'] as $needle) {
            $this->assertStringContainsString($needle, $scenes['products']);
        }
    }

    public function test_the_create_order_guide_walks_through_the_whole_order(): void
    {
        [$reseller, $host] = $this->portal('guide-orders.example.test');
        $this->actingAs($reseller, 'customer');

        $steps = array_filter(ResellerPortalGuide::steps(), fn (array $step): bool => in_array('create-order', $step['pages'], true));
        $ids = array_column($steps, 'id');

        $this->assertSame([
            'order-method', 'order-own', 'order-zero', 'order-customer', 'order-phone', 'order-address', 'order-pick',
            'order-option', 'order-lines', 'order-more', 'order-advance', 'order-amount', 'order-summary', 'order-sent',
        ], array_values($ids), 'The order guide follows the form from top to bottom.');

        // The one-minute overview keeps its four order steps; the rest belong to the page guide only.
        $overview = array_column(array_filter($steps, fn (array $step): bool => $step['overview']), 'id');
        $this->assertSame(['order-method', 'order-customer', 'order-lines', 'order-summary'], array_values($overview));

        $scenes = $this->scenes($host);

        foreach (['create', 'create-own'] as $scene) {
            $this->assertArrayHasKey($scene, $scenes);
        }

        foreach (['id="rg-r-zero"', 'id="rg-fraudcard"', 'id="rg-qty-c"', 'id="rg-prod-p"', 'id="rg-opt-o"', 'id="rg-bar-c"'] as $needle) {
            $this->assertStringContainsString($needle, $scenes['create']);
        }

        foreach (['id="rg-courier"', 'id="rg-parcel"', 'id="rg-advance"', 'id="rg-amount"'] as $needle) {
            $this->assertStringContainsString($needle, $scenes['create-own']);
        }
    }

    /** @return array<string, string> scene name => its markup, from the endpoint the player reads */
    protected function scenes(string $host): array
    {
        $html = $this->get("http://{$host}/portal/guide-scenes")->assertOk()->getContent();
        preg_match_all('/<template data-rg-scene="([^"]+)">(.*?)<\/template>/s', $html, $found, PREG_SET_ORDER);

        return collect($found)->mapWithKeys(fn (array $m): array => [$m[1] => $m[2]])->all();
    }

    /** @return array{0: Customer, 1: string} */
    protected function portal(string $domain): array
    {
        $company = Company::query()->create([
            'name' => 'Portal '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        app(CompanyContext::class)->set($company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Tab Reseller', 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved', 'reseller_slug' => 'shop-'.Str::lower(Str::random(6)), 'business_name' => 'Tab Shop',
            'password' => Hash::make('secret-password'), 'is_active' => true,
        ]);

        return [$reseller, 'reseller.'.$domain];
    }
}
