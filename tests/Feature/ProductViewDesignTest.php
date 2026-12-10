<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductViewDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_view_uses_the_approved_cards_folds_and_stacked_relations(): void
    {
        $company = Company::query()->create([
            'name' => 'Product View Co', 'slug' => 'product-view-co', 'invoice_prefix' => 'PVC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        $category = Category::query()->create(['name' => 'Lighting', 'slug' => 'lighting']);
        $product = Product::query()->create([
            'company_id' => $company->getKey(),
            'category_id' => $category->getKey(),
            'name' => 'Smart LED Bulb 12W',
            'sku' => 'LED-12W',
            'barcode' => '8901234567890',
            'brand' => 'Lumina',
            'unit' => 'pcs',
            'cost_price' => 320,
            'sale_price' => 499,
            'price' => 499,
            'stock' => 8,
            'reorder_level' => 10,
            'vat_rate' => 5,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
            'description' => 'Warm-white dimmable bulb with a low standby draw.',
            'image' => 'products/smart-led-bulb.jpg',
            'has_variants' => true,
            'moq' => 2,
            'tier_prices' => [
                ['min_qty' => 10, 'price' => 450],
                ['min_qty' => 50, 'price' => 420],
            ],
        ]);

        ProductVariant::query()->create([
            'company_id' => $company->getKey(),
            'product_id' => $product->getKey(),
            'sku' => 'LED-12W-WARM',
            'options' => ['Colour' => 'Warm White'],
            'sale_price' => 499,
            'stock' => 8,
            'is_active' => true,
        ]);

        $html = $this->get('/admin/inventory/products/'.$product->getKey())
            ->assertOk()
            ->assertSee('Smart LED Bulb 12W')
            ->assertSee('LED-12W')
            ->assertSee('Lighting')
            ->assertSee('Wholesale & reseller')
            ->assertSee('Tiered prices')
            ->assertSee('Colour: Warm White')
            ->assertSee('Description')
            ->assertSee('Stock Movement History')
            ->assertSee('Videos')
            ->getContent();

        $this->assertStringContainsString('zz-pd-head', $html);
        $this->assertStringContainsString('zz-pd-media', $html);
        $this->assertStringContainsString('smart-led-bulb.jpg', $html);
        $this->assertStringContainsString('zz-pd-facts', $html);
        $this->assertStringContainsString('zz-pd-card', $html);
        $this->assertStringContainsString('zz-pd-fold', $html);
        $this->assertStringContainsString('zz-pd-ledger', $html);
        $this->assertStringContainsString('zz-pd-relations', $html);
    }

    public function test_product_view_renders_without_optional_media_or_variations(): void
    {
        $company = Company::query()->create([
            'name' => 'Plain Product Co', 'slug' => 'plain-product-co', 'invoice_prefix' => 'PPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        $product = Product::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Plain Product',
            'sku' => 'PLAIN-1',
            'sale_price' => 100,
            'price' => 100,
            'stock' => 0,
            'reorder_level' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        $this->get('/admin/inventory/products/'.$product->getKey())
            ->assertOk()
            ->assertSee('Plain Product')
            ->assertSee('No description.')
            ->assertSee('zz-pd-media is-missing-image', false)
            ->assertSee('zz-pd-media-empty', false)
            ->assertDontSee('zz-pd-variants', false);
    }
}
