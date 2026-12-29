<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Category and warehouse cards on a phone: only what is unusual, numbers and dates in the screen's language. */
class CatalogPagesPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $admin->defaultCompany();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey(), SetAdminLocale::SESSION_KEY => 'bn']);
    }

    public function test_an_active_category_says_nothing_about_it_and_counts_in_the_screen_language(): void
    {
        $category = Category::query()->create(['name' => 'Lamps', 'slug' => 'lamps', 'is_active' => true]);
        Product::query()->create(['name' => 'Desk Lamp', 'sku' => 'L-1', 'category_id' => $category->getKey(), 'price' => 100, 'sale_price' => 100, 'is_active' => true]);
        Category::query()->create(['name' => 'Old', 'slug' => 'old', 'is_active' => false]);

        $this->get('/admin/inventory/categories')
            ->assertOk()
            ->assertSee('প্রোডাক্ট ১')
            ->assertDontSee('zz-category-card-status-ok', false)
            ->assertSee('<span class="zz-category-card-status">নিষ্ক্রিয়</span>', false);

        $this->get('/admin/inventory/categories/'.$category->getKey())
            ->assertOk()
            ->assertSee(LocalTime::date($category->created_at));
    }

    public function test_an_active_warehouse_has_no_status_chip(): void
    {
        $this->get('/admin/inventory/warehouses')
            ->assertOk()
            ->assertSee('zz-warehouse-card', false)
            ->assertDontSee('zz-warehouse-card-status', false);
    }
}
