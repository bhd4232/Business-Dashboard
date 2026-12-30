<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\StorxShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** `php artisan storx:shift-resellers` and the old store addresses of a moved reseller (owner 2026-12-30). */
class StorxShiftResellersTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->withoutVite();
        config(['services.storx.domain' => 'storx.cc']);
        $this->company = $this->makeCompany('zz');
        $this->key = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL)[1];
    }

    public function test_a_dry_run_lists_everything_and_changes_nothing(): void
    {
        $alice = $this->reseller('01711000001', ['reseller_subdomain' => 'alice', 'reseller_slug' => 'alice-shop']);
        $bob = $this->reseller('01711000002', ['reseller_slug' => 'bob-shop']);

        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey()])
            ->expectsOutputToContain('DRY RUN, nothing changed')
            ->expectsOutputToContain('Run again with --apply to give 2 reseller(s)')
            ->assertSuccessful();

        $this->assertNull($alice->fresh()->storx_label);
        $this->assertNull($bob->fresh()->storx_label);
    }

    public function test_the_address_comes_from_the_subdomain_else_the_store_link(): void
    {
        $alice = $this->reseller('01711000001', ['reseller_subdomain' => 'alice', 'reseller_slug' => 'alice-shop']);
        $bob = $this->reseller('01711000002', ['reseller_slug' => 'Bob-Shop']);

        $this->artisan('storx:shift-resellers', ['--company' => 'zz.example.test', '--apply' => true])
            ->expectsOutputToContain('APPLIED')
            ->assertSuccessful();

        $this->assertSame('alice', $alice->fresh()->storx_label);
        $this->assertSame('bob-shop', $bob->fresh()->storx_label);
        $this->assertNotNull($alice->fresh()->storx_shifted_at);
        // Nothing else about the reseller changes: the old store and portal go on as before.
        $this->assertSame('alice', $alice->fresh()->reseller_subdomain);
        $this->assertSame('alice-shop', $alice->fresh()->reseller_slug);
        $this->assertSame('approved', $alice->fresh()->reseller_status);
    }

    public function test_conflicts_are_listed_and_left_alone(): void
    {
        $other = $this->makeCompany('other');
        $this->reseller('01811000001', ['reseller_slug' => 'taken-one', 'storx_label' => 'taken-one'], $other);
        app(CompanyContext::class)->set($this->company);

        $already = $this->reseller('01711000001', ['reseller_subdomain' => 'old-name', 'storx_label' => 'chosen-on-storx']);
        $reserved = $this->reseller('01711000002', ['reseller_subdomain' => 'bkash', 'reseller_slug' => 'bkash-store']);
        $invalid = $this->reseller('01711000003', ['reseller_slug' => 'ab']);
        $taken = $this->reseller('01711000004', ['reseller_slug' => 'taken-one']);
        $twinA = $this->reseller('01711000005', ['reseller_subdomain' => 'rahim', 'reseller_slug' => 'rahim-a']);
        $twinB = $this->reseller('01711000006', ['reseller_slug' => 'rahim']);
        $off = $this->reseller('01711000007', ['reseller_slug' => 'sleeping', 'is_active' => false]);
        $none = $this->reseller('01711000008', []);
        Customer::withoutGlobalScopes()->whereKey($none->getKey())->update(['reseller_slug' => null]);
        $clean = $this->reseller('01711000009', ['reseller_slug' => 'clean-store']);

        $plan = collect(StorxShift::plan($this->company))->mapWithKeys(fn (array $row): array => [$row['reseller']->getKey() => $row]);
        $this->assertSame(StorxShift::ALREADY, $plan[$already->getKey()]['status']);
        $this->assertSame(StorxShift::RESERVED, $plan[$reserved->getKey()]['status']);
        $this->assertSame('bkash-store', $plan[$reserved->getKey()]['suggestion']);
        $this->assertSame(StorxShift::INVALID, $plan[$invalid->getKey()]['status']);
        $this->assertSame(StorxShift::TAKEN, $plan[$taken->getKey()]['status']);
        $this->assertSame(StorxShift::DUPLICATE, $plan[$twinA->getKey()]['status']);
        $this->assertSame(StorxShift::DUPLICATE, $plan[$twinB->getKey()]['status']);
        $this->assertSame('rahim-a', $plan[$twinA->getKey()]['suggestion']);
        $this->assertSame(StorxShift::SWITCHED_OFF, $plan[$off->getKey()]['status']);
        $this->assertSame(StorxShift::NO_ADDRESS, $plan[$none->getKey()]['status']);
        $this->assertSame(StorxShift::CLEAN, $plan[$clean->getKey()]['status']);

        $csv = tempnam(sys_get_temp_dir(), 'shift');
        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--apply' => true, '--csv' => $csv])
            ->expectsOutputToContain('7 reseller(s) for the owner to decide')
            ->assertSuccessful();

        $this->assertSame('chosen-on-storx', $already->fresh()->storx_label);
        $this->assertNull($already->fresh()->storx_shifted_at);
        foreach ([$reserved, $invalid, $taken, $twinA, $twinB, $off, $none] as $left) {
            $this->assertNull($left->fresh()->storx_label);
        }
        $this->assertSame('clean-store', $clean->fresh()->storx_label);
        $this->assertStringContainsString('same address as another reseller', (string) file_get_contents($csv));
        @unlink($csv);
    }

    public function test_running_it_again_changes_nothing_more(): void
    {
        $alice = $this->reseller('01711000001', ['reseller_subdomain' => 'alice']);
        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--apply' => true])->assertSuccessful();
        $first = $alice->fresh()->storx_shifted_at;

        $this->travel(1)->days();
        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--apply' => true])->assertSuccessful();

        $this->assertSame('alice', $alice->fresh()->storx_label);
        $this->assertTrue($first->equalTo($alice->fresh()->storx_shifted_at));
    }

    public function test_an_address_chosen_meanwhile_is_never_overwritten(): void
    {
        $alice = $this->reseller('01711000001', ['reseller_subdomain' => 'alice']);
        Customer::withoutGlobalScopes()->whereKey($alice->getKey())->update(['storx_label' => 'alice-new']);

        $this->assertSame(StorxShift::ALREADY, StorxShift::give($alice, 'alice'));
        $this->assertSame('alice-new', $alice->fresh()->storx_label);
    }

    public function test_a_moved_reseller_signs_in_to_storx_with_the_old_password_and_keeps_the_store(): void
    {
        $alice = $this->reseller('01711000001', ['reseller_subdomain' => 'alice', 'reseller_brand_color' => '#0F766E']);
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Kept Item', 'sku' => 'K1', 'price' => 600, 'sale_price' => 600, 'cost_price' => 300,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            'tier_prices' => [['min_qty' => 1, 'price' => 400]],
        ]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 20]);
        ResellerProduct::query()->create(['customer_id' => $alice->getKey(), 'product_id' => $product->getKey(), 'is_active' => true, 'price' => 650]);

        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--apply' => true])->assertSuccessful();

        $token = $this->postJson('/api/v1/reseller/login', ['identifier' => '01711000001', 'password' => 'old-password'], ['Authorization' => 'Bearer '.$this->key])
            ->assertOk()->json('data.token');
        $this->getJson('/api/v1/reseller/me', ['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token])
            ->assertOk()->assertJsonPath('data.store_label', 'alice');
        // The store opens at once, with the products and prices the reseller already had.
        $this->getJson('/api/v1/stores/alice', ['Authorization' => 'Bearer '.$this->key])->assertOk();
        $list = $this->getJson('/api/v1/stores/alice/products', ['Authorization' => 'Bearer '.$this->key])->assertOk()->assertJsonPath('total', 1);
        $this->assertEquals(650, $list->json('data.0.price'));
    }

    public function test_old_store_links_lead_to_storx_only_while_switched_on(): void
    {
        $alice = $this->reseller('01711000001', ['reseller_subdomain' => 'alice', 'reseller_slug' => 'alice-shop']);
        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--apply' => true])->assertSuccessful();

        $this->assertNotSame(308, $this->get('http://alice.zz.example.test/products')->getStatusCode());

        $this->company->forceFill(['storx_old_store_redirect' => true])->save();

        $this->get('http://alice.zz.example.test/products?utm_source=fb')->assertStatus(308)->assertRedirect('https://alice.storx.cc/products?utm_source=fb');
        $this->get('http://alice.zz.example.test/product/kept-item')->assertStatus(308)->assertRedirect('https://alice.storx.cc/product/kept-item');
        $this->get('http://alice.zz.example.test/')->assertStatus(308)->assertRedirect('https://alice.storx.cc/');
        $this->get('http://zz.example.test/store/alice-shop')->assertStatus(308)->assertRedirect('https://alice.storx.cc/');
        $this->get('http://zz.example.test/store/alice-shop/category/phones')->assertStatus(308)->assertRedirect('https://alice.storx.cc/category/phones');
        $this->get('http://zz.example.test/store/alice-shop/pages/privacy-policy')->assertStatus(308)->assertRedirect('https://alice.storx.cc/');

        // A cart or checkout in progress, and every form, stay on the old store.
        $this->assertNotSame(308, $this->get('http://alice.zz.example.test/cart')->getStatusCode());
        $this->assertNotSame(308, $this->get('http://zz.example.test/store/alice-shop/checkout')->getStatusCode());
        $this->assertNotSame(308, $this->post('http://zz.example.test/store/alice-shop/cart/items/kept-item')->getStatusCode());

        // The main store of the company is never sent anywhere.
        $this->assertNotSame(308, $this->get('http://zz.example.test/products')->getStatusCode());

        // Undone: the old store serves its links again.
        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--rollback' => true, '--apply' => true])->assertSuccessful();
        $this->assertNull($alice->fresh()->storx_label);
        $this->assertNotSame(308, $this->get('http://alice.zz.example.test/products')->getStatusCode());
    }

    public function test_a_reseller_without_a_storx_address_keeps_the_old_store(): void
    {
        $this->reseller('01711000001', ['reseller_subdomain' => 'alice', 'reseller_slug' => 'alice-shop']);
        $this->company->forceFill(['storx_old_store_redirect' => true])->save();

        $this->assertNotSame(308, $this->get('http://alice.zz.example.test/products')->getStatusCode());
        $this->assertNotSame(308, $this->get('http://zz.example.test/store/alice-shop')->getStatusCode());
    }

    public function test_rollback_clears_only_the_addresses_the_command_gave(): void
    {
        $moved = $this->reseller('01711000001', ['reseller_subdomain' => 'alice']);
        $own = $this->reseller('01711000002', ['reseller_slug' => 'bob-shop', 'storx_label' => 'bob']);
        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--apply' => true])->assertSuccessful();

        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--rollback' => true])
            ->expectsOutputToContain('DRY RUN, nothing changed: 1 reseller(s)')
            ->assertSuccessful();
        $this->assertSame('alice', $moved->fresh()->storx_label);

        $this->artisan('storx:shift-resellers', ['--company' => $this->company->getKey(), '--rollback' => true, '--apply' => true])
            ->expectsOutputToContain('1 reseller(s) taken off StorX')
            ->assertSuccessful();

        $this->assertNull($moved->fresh()->storx_label);
        $this->assertNull($moved->fresh()->storx_shifted_at);
        $this->assertSame('bob', $own->fresh()->storx_label);
        $this->assertSame('alice', $moved->fresh()->reseller_subdomain);
    }

    public function test_the_company_is_required(): void
    {
        $this->artisan('storx:shift-resellers')->expectsOutputToContain('--company')->assertFailed();
    }

    protected function makeCompany(string $slug): Company
    {
        $company = Company::query()->create([
            'name' => 'ZamZam '.$slug, 'slug' => $slug, 'domain' => $slug.'.example.test', 'domain_verified' => true, 'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true, 'reseller_subdomains_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'reseller_cost_per_unit' => 10, 'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    /** @param  array<string, mixed>  $fields */
    protected function reseller(string $phone, array $fields, ?Company $company = null): Customer
    {
        $customer = new Customer(['name' => 'Person '.$phone, 'phone' => $phone, 'is_active' => true, 'reseller_status' => 'approved', 'business_name' => 'Shop '.$phone]);
        $customer->company_id = ($company ?? $this->company)->getKey();
        $customer->forceFill(['password' => Hash::make('old-password')] + $fields)->save();

        return $customer->fresh();
    }
}
