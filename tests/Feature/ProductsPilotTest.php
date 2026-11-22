<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductsPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_list_has_approved_kpis_tabs_and_phone_card(): void
    {
        $company = Company::query()->create([
            'name' => 'Product Co', 'slug' => 'product-co', 'invoice_prefix' => 'PRD',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);

        $category = Category::query()->create(['name' => 'Pilot Category', 'slug' => 'pilot-category', 'is_active' => true]);

        Product::query()->create([
            'name' => 'Pilot Product', 'sku' => 'PILOT-1', 'category_id' => $category->getKey(),
            'price' => 100, 'sale_price' => 100, 'cost_price' => 60, 'stock' => 2,
            'reorder_level' => 5, 'unit' => 'pcs', 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE, 'image' => 'products/pilot-product.jpg',
        ]);

        Product::query()->create([
            'name' => 'Camera Stand', 'sku' => 'PILOT-2', 'category_id' => $category->getKey(),
            'price' => 200, 'sale_price' => 200, 'cost_price' => 120, 'stock' => 4,
            'reorder_level' => 2, 'unit' => 'pcs', 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        $html = $this->get('/admin/inventory/products')->assertOk()->getContent();

        foreach (['Total SKU', 'Active SKU', 'Low stock', 'Stock value'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        foreach (['All', 'Active', 'Inactive', 'Low stock'] as $tab) {
            $this->assertStringContainsString($tab, $html);
        }

        $this->assertStringContainsString('zz-product-card', $html);
        $this->assertStringContainsString('zz-product-card-media', $html);
        $this->assertStringContainsString('zz-product-list-thumb', $html);
        $this->assertStringContainsString('pilot-product.jpg', $html);
        $this->assertStringContainsString('Pilot Product', $html);
        $this->assertStringContainsString('Camera Stand', $html);
        $this->assertStringContainsString('zz-list-page', $html);
    }
}
