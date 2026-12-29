<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

/**
 * The product form's four tabs (approved mockup, 2026-12-26). The promise of the first tab is that a new
 * product needs nothing from the other three.
 */
class ProductFormTabsTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    public function test_the_form_is_split_into_four_tabs(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(CreateProduct::class)
            ->assertSeeInOrder(['Basic Information', 'Photos and variations', 'Website', 'Other'])
            ->assertFormFieldExists('name')
            ->assertFormFieldExists('image')
            ->assertFormFieldExists('description')
            ->assertFormFieldExists('barcode')
            ->assertFormFieldExists('moq');
    }

    public function test_a_product_is_saved_with_only_the_first_tab_filled(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $category = Category::query()->create(['name' => 'Tabs Category', 'slug' => 'tabs-category']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'First Tab Only',
                'category_id' => $category->getKey(),
                'sku' => 'TAB-001',
                'sale_price' => 120,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('sku', 'TAB-001')->sole();
        $this->assertSame('pcs', $product->unit);
        $this->assertSame(Product::STATUS_AVAILABLE, $product->status);
        $this->assertTrue($product->is_active);
    }
}
