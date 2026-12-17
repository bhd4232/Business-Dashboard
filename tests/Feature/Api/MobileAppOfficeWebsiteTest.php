<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** O21 Website page and the CEO home's Website tile (docs/mobile-app/WEBSITE-TILE-PLAN.md). */
class MobileAppOfficeWebsiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_owner_sees_each_site_and_todays_website_orders(): void
    {
        $company = $this->company('Gadget', ['domain' => 'gadget-shop.test']);
        $owner = $this->staffOf($company, 'super_admin');

        app(CompanyContext::class)->within($company, function () use ($company): void {
            StorefrontSetting::query()->create([
                'company_id' => $company->id, 'site_type' => StorefrontSetting::SITE_NEXTJS,
                'nextjs_site_enabled' => false, 'nextjs_site_domain' => 'gadget-next.test',
            ]);
            $customer = Customer::query()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01711000111', 'is_active' => true]);
            foreach ([[Order::SOURCE_STOREFRONT, Order::STATUS_DRAFT, 1200], [Order::SOURCE_OFFER, Order::STATUS_CONFIRMED, 800], [Order::SOURCE_ADMIN, Order::STATUS_CONFIRMED, 5000]] as [$source, $status, $total]) {
                $order = Order::query()->create([
                    'company_id' => $company->id, 'customer_id' => $customer->id, 'customer_name' => 'Rahim',
                    'status' => $status, 'order_date' => now()->toDateString(), 'source' => $source,
                ]);
                $order->forceFill(['total_amount' => $total])->saveQuietly();
            }
        });

        $this->getJson('/api/v1/app/office/website', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('companies.0.company_id', $company->id)
            ->assertJsonPath('companies.0.sites.0.type', 'store')
            ->assertJsonPath('companies.0.sites.0.domain', 'gadget-shop.test')
            ->assertJsonPath('companies.0.sites.0.online', true)
            ->assertJsonPath('companies.0.sites.1.type', 'nextjs')
            ->assertJsonPath('companies.0.sites.1.online', false)
            ->assertJsonPath('companies.0.orders_today', 2)
            ->assertJsonPath('companies.0.orders_today_amount', '2000.00')
            ->assertJsonPath('companies.0.pending_orders', 1)
            ->assertJsonPath('companies.0.pending_amount', '1200.00');
    }

    public function test_staff_without_settings_manage_is_refused(): void
    {
        $company = $this->company('Gadget', ['domain' => 'gadget-shop.test']);

        $this->getJson('/api/v1/app/office/website', $this->bearer($this->tokenFor($this->staffOf($company, 'sales_staff'))))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');
    }

    public function test_staff_only_see_their_own_companies(): void
    {
        $mine = $this->company('Mine', ['domain' => 'mine-shop.test']);
        $this->company('Other', ['domain' => 'other-shop.test']);
        UserRole::query()->create(['name' => 'Site Admin', 'slug' => 'site_admin', 'permissions' => ['dashboard.view', 'settings.manage'], 'is_active' => true]);
        $siteAdmin = $this->staffOf($mine, 'site_admin');

        $this->getJson('/api/v1/app/office/website', $this->bearer($this->tokenFor($siteAdmin)))
            ->assertOk()
            ->assertJsonCount(1, 'companies')
            ->assertJsonPath('companies.0.company_id', $mine->id);
    }

    public function test_home_tile_follows_the_sites(): void
    {
        $company = $this->company('Alpha', ['ims_enabled' => true, 'ims_domain' => 'ims-alpha.test']);
        $token = $this->tokenFor($this->staffOf($company, 'super_admin'));

        // No domain and no Next.js site: no website, the tile says "soon".
        $this->getJson('/api/v1/app/office/home', $this->bearer($token))->assertOk()->assertJsonPath('website_online', null);

        // A Next.js site that is switched off: offline.
        $setting = app(CompanyContext::class)->within($company, fn () => StorefrontSetting::query()->create([
            'company_id' => $company->id, 'site_type' => StorefrontSetting::SITE_NEXTJS, 'nextjs_site_enabled' => false,
        ]));
        $this->getJson('/api/v1/app/office/home', $this->bearer($token))->assertOk()->assertJsonPath('website_online', false);

        // Switched on: online.
        $setting->forceFill(['nextjs_site_enabled' => true])->saveQuietly();
        $this->getJson('/api/v1/app/office/home', $this->bearer($token))->assertOk()->assertJsonPath('website_online', true);
    }

    public function test_a_switched_on_site_that_does_not_answer_is_not_counted_as_running(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['https://down-shop.test*' => Http::response('', 503), '*' => Http::response('ok', 200)]);
        $up = $this->company('Up', ['domain' => 'up-shop.test']);
        $down = $this->company('Down', ['domain' => 'down-shop.test']);
        $owner = $this->staffOf($up, 'super_admin');

        app(CompanyContext::class)->within($up, fn () => StorefrontSetting::query()->create([
            'company_id' => $up->id, 'site_type' => StorefrontSetting::SITE_NEXTJS, 'nextjs_site_enabled' => true,
        ]));

        $json = $this->getJson('/api/v1/app/office/website', $this->bearer($this->tokenFor($owner)))->assertOk()->json('companies');
        $byName = collect($json)->keyBy('company_name');

        $this->assertTrue($byName['Up']['sites'][0]['reachable']);
        // Switched on, but no address: nobody can open it.
        $this->assertFalse($byName['Up']['sites'][1]['reachable']);
        $this->assertTrue($byName['Down']['sites'][0]['online']);
        $this->assertFalse($byName['Down']['sites'][0]['reachable']);
        $this->assertNotNull($down);
    }

    public function test_website_lists_can_be_kept_to_one_company(): void
    {
        $a = $this->company('Alpha', ['domain' => 'alpha-shop.test']);
        $b = $this->company('Beta', ['domain' => 'beta-shop.test']);
        $owner = $this->staffOf($a, 'super_admin');
        foreach ([$a, $b] as $company) {
            app(CompanyContext::class)->within($company, fn () => \App\Models\Lead::query()->create([
                'company_id' => $company->id, 'name' => 'Buyer of '.$company->name, 'phone' => '0171100'.$company->id, 'status' => 'new', 'source' => 'website',
            ]));
        }
        $token = $this->tokenFor($owner);

        $this->getJson('/api/v1/app/office/websites/leads', $this->bearer($token))->assertOk()->assertJsonCount(2, 'items');
        $this->getJson('/api/v1/app/office/websites/leads?company='.$b->id, $this->bearer($token))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.company_id', $b->id);
        $this->getJson('/api/v1/app/office/products?company='.$a->id, $this->bearer($token))->assertOk();
        $this->getJson('/api/v1/app/office/websites/content/blog_posts?company='.$a->id, $this->bearer($token))->assertOk();
    }

    public function test_each_company_sends_its_erp_logo_for_the_website_switch(): void
    {
        $withLogo = $this->company('Logo Co', ['domain' => 'logo-shop.test']);
        $withLogo->forceFill(['logo' => app(\App\Services\CompanyStorageService::class)->publicDirectory($withLogo, 'company').'/brand.webp'])->saveQuietly();
        $storeLogo = $this->company('Store Logo Co', ['domain' => 'store-logo-shop.test']);
        app(CompanyContext::class)->within($storeLogo, fn () => StorefrontSetting::query()->create([
            'company_id' => $storeLogo->id, 'site_type' => StorefrontSetting::SITE_NEXTJS, 'nextjs_site_enabled' => false,
            'logo' => app(\App\Services\CompanyStorageService::class)->publicDirectory($storeLogo, 'storefront').'/site-logo.webp',
        ]));
        $none = $this->company('Plain Co', ['domain' => 'plain-shop.test']);
        $owner = $this->staffOf($withLogo, 'super_admin');

        $byName = collect($this->getJson('/api/v1/app/office/website', $this->bearer($this->tokenFor($owner)))->assertOk()->json('companies'))->keyBy('company_name');

        // The ERP's company logo, as a full address the phone can fetch.
        $this->assertStringEndsWith('/brand.webp', (string) $byName['Logo Co']['logo_url']);
        $this->assertNotFalse(filter_var($byName['Logo Co']['logo_url'], FILTER_VALIDATE_URL));
        // No company logo: the storefront's logo.
        $this->assertStringEndsWith('/site-logo.webp', (string) $byName['Store Logo Co']['logo_url']);
        // Neither: null, the app shows the initials.
        $this->assertNull($byName['Plain Co']['logo_url']);
        $this->assertNotNull($none);
    }

    private function company(string $name, array $extra = []): Company
    {
        return Company::query()->create(['name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'currency' => 'BDT', 'is_active' => true] + $extra);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
