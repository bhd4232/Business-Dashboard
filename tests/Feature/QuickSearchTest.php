<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickSearchTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Search Co', 'slug' => 'search-co', 'invoice_prefix' => 'SRCH',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);

        app(CompanyContext::class)->set($this->company);
        $this->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_phone_search_returns_pages_and_company_records(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Product::query()->create([
            'name' => 'Searchable Lamp',
            'sku' => 'SEARCH-LAMP',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 4,
            'is_active' => true,
        ]);
        Customer::query()->create([
            'name' => 'Searchable Buyer',
            'phone' => '01799999999',
            'opening_balance' => 0,
            'is_active' => true,
        ]);

        $response = $this->getJson(route('filament.admin.quick-search', ['q' => 'Searchable']))
            ->assertOk();

        $content = $response->getContent();

        $this->assertStringContainsString('Searchable Lamp', $content);
        $this->assertStringContainsString('Searchable Buyer', $content);
        $this->assertStringContainsString('Products', $content);
        $this->assertStringContainsString('Customers', $content);
    }

    public function test_phone_search_pages_show_their_full_navigation_path_and_records_show_their_section(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->getJson(route('filament.admin.quick-search', ['q' => 'Orders']))
            ->assertOk()
            ->assertJsonFragment(['details' => 'Sales · Orders']);

        Customer::query()->create([
            'name' => 'Path Buyer',
            'phone' => '01788888888',
            'opening_balance' => 0,
            'is_active' => true,
        ]);

        $this->getJson(route('filament.admin.quick-search', ['q' => 'Path Buyer']))
            ->assertOk()
            ->assertJsonFragment(['details' => 'Sales · Customers · 01788888888']);
    }

    public function test_the_phone_search_overlay_remembers_recent_searches_and_lists_them(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $html = file_get_contents(resource_path('views/filament/partials/phone-search-trigger.blade.php'));

        $this->assertStringContainsString("recentKey = 'zz-phone-search-recent'", $html);
        $this->assertStringContainsString('data-zz-phone-search-recent-query', $html);
        $this->assertStringContainsString('data-zz-phone-search-recent-clear', $html);
        $this->assertStringContainsString('Recent searches', $html);
        $this->assertSame('সাম্প্রতিক অনুসন্ধান', json_decode(file_get_contents(lang_path('bn.json')), true)['Recent searches']);
    }

    public function test_a_short_query_returns_no_results(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->getJson(route('filament.admin.quick-search', ['q' => 's']))
            ->assertOk()
            ->assertExactJson(['groups' => []]);
    }

    public function test_guests_cannot_search_the_admin_panel(): void
    {
        $this->get(route('filament.admin.quick-search', ['q' => 'order']))
            ->assertRedirect();
    }
}
