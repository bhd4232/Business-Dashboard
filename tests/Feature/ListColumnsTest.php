<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The product list opens with the few columns needed at a glance (approved mockup); the rest are in the column button. */
class ListColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_product_list_opens_short_and_the_other_columns_can_be_turned_on(): void
    {
        $company = Company::query()->create([
            'name' => 'Columns Co', 'slug' => 'columns-co', 'invoice_prefix' => 'COL',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $list = Livewire::test(ListProducts::class);

        foreach (['name', 'sku', 'sale_price', 'stock', 'status'] as $column) {
            $list->assertCanRenderTableColumn($column);
        }

        // "Shared with" is closed here because this company shares no stock (BulkLinkStockPoolsTest covers the other case).
        foreach (['category.name', 'brand', 'stock_pool', 'reorder_level', 'is_active'] as $column) {
            $list->assertTableColumnExists($column)->assertCanNotRenderTableColumn($column);
        }
    }
}
