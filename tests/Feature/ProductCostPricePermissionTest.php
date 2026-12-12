<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Support\ProductListData;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Product cost prices are seen only by a Super Admin and by roles given "Inventory: See product cost price"
 * (owner request 2026-12-07); nobody else gets it by default.
 */
class ProductCostPricePermissionTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Cost Co', 'slug' => 'cost-co', 'invoice_prefix' => 'CST',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);

        $category = Category::query()->create(['name' => 'Cases', 'slug' => 'cases', 'is_active' => true]);
        $this->product = Product::query()->create([
            'name' => 'Cost Thing', 'category_id' => $category->getKey(), 'sku' => 'CST-1', 'price' => 100, 'sale_price' => 100,
            'cost_price' => 77, 'stock' => 5, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    private function roleUser(array $permissions): User
    {
        UserRole::query()->create(['name' => 'Stock Keeper', 'slug' => 'stock_keeper', 'permissions' => $permissions, 'is_active' => true]);

        return User::factory()->create(['role' => 'stock_keeper', 'is_active' => true]);
    }

    public function test_built_in_roles_do_not_have_it_and_a_super_admin_does(): void
    {
        foreach (['manager', 'sales_staff'] as $role) {
            $this->assertNotContains('inventory.view_cost_price', User::ROLE_PERMISSIONS[$role]);
        }

        $this->assertTrue(User::factory()->create(['role' => 'super_admin', 'is_active' => true])->canSeeCostPrice());
        $this->assertFalse(User::factory()->create(['role' => 'manager', 'is_active' => true])->canSeeCostPrice());
        $this->assertArrayHasKey('inventory.view_cost_price', User::CUSTOM_PERMISSION_OPTIONS);
    }

    public function test_a_role_with_the_permission_sees_the_cost_and_one_without_does_not(): void
    {
        $this->actingAs($this->roleUser(['inventory.view', 'inventory.update']));
        $this->assertFalse(User::currentCanSeeCostPrice());

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->assertTrue(User::currentCanSeeCostPrice());
    }

    public function test_the_edit_form_hides_the_cost_field_and_saving_keeps_the_cost(): void
    {
        $this->actingAs($this->roleUser(['inventory.view', 'inventory.update']));

        Livewire::test(EditProduct::class, ['record' => $this->product->getKey()])
            ->assertFormFieldIsHidden('cost_price')
            ->set('data.name', 'Cost Thing 2')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Cost Thing 2', $this->product->fresh()->name);
        $this->assertEquals(77, $this->product->fresh()->cost_price);
    }

    public function test_the_edit_form_shows_the_cost_field_to_a_super_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(EditProduct::class, ['record' => $this->product->getKey()])
            ->assertFormFieldIsVisible('cost_price');
    }

    public function test_the_stock_value_card_is_for_those_who_may_see_costs(): void
    {
        $this->actingAs($this->roleUser(['inventory.view']));
        $this->assertCount(3, ProductListData::cards());

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->assertCount(4, ProductListData::cards());
    }

    public function test_the_stock_value_and_purchase_cost_figures_are_hidden_without_the_permission(): void
    {
        $labels = fn (): array => array_column((new \App\Filament\Resources\Products\Widgets\ProductStatsOverview)->stats(), 'label');

        $this->actingAs($this->roleUser(['inventory.view']));
        $this->assertNotContains('Total Stock Value', $labels());
        $this->assertNotContains('Total Purchase Cost', $labels());
        $this->assertContains('Total SKU', $labels());

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->assertContains('Total Stock Value', $labels());
        $this->assertContains('Total Purchase Cost', $labels());
    }
}
