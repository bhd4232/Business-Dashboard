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
            'earnings' => 'earnings', 'withdrawals' => 'withdrawals',
        ] as $path => $key) {
            $this->get("http://{$host}/portal/{$path}")->assertOk()->assertSee('data-rg-open="'.$key.'"', false);
        }
    }

    public function test_the_overview_stays_under_a_minute_and_every_page_has_steps_that_exist_on_a_drawn_screen(): void
    {
        [$reseller, $host] = $this->portal('guide-steps.example.test');
        $html = $this->actingAs($reseller, 'customer')->get("http://{$host}/portal/dashboard")->getContent();

        $steps = ResellerPortalGuide::steps();
        $overview = array_filter($steps, fn (array $step): bool => $step['overview']);

        $this->assertLessThanOrEqual(60, count($overview) * ResellerPortalGuide::OVERVIEW_STEP_MS / 1000, 'The overview video must fit in one minute.');

        foreach (ResellerPortalGuide::pageKeys() as $page) {
            $this->assertNotEmpty(array_filter($steps, fn (array $step): bool => in_array($page, $step['pages'], true)), "Page {$page} needs at least one step.");
        }

        foreach ($steps as $step) {
            $this->assertStringContainsString('data-rg-scene="'.$step['scene'].'"', $html, "Scene {$step['scene']} is missing.");
            $this->assertStringContainsString('id="'.ltrim($step['target'], '#').'"', $html, "Target {$step['target']} is missing on its screen.");
            $this->assertNotSame('', $step['title']);
            $this->assertNotSame('', $step['text']);
        }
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
