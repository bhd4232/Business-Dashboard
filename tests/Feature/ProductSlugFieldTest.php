<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The product page's web address (slug) on the product form (ZamZam Gadget site request, 2026-12-18): it is made from
 * the name once, a rename keeps it, a second product of the same name gets "-2", and staff can see and correct it.
 */
class ProductSlugFieldTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Slug Co', 'slug' => 'slug-co', 'invoice_prefix' => 'SLG',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->category = Category::query()->create(['name' => 'Fans', 'slug' => 'fans', 'is_active' => true]);
    }

    public function test_the_slug_is_made_once_a_rename_keeps_it_and_a_same_name_product_gets_a_number(): void
    {
        $first = $this->product('Rechargeable Fan', 'FAN-1');
        $second = $this->product('Rechargeable Fan', 'FAN-2');

        $this->assertSame('rechargeable-fan', $first->slug);
        $this->assertSame('rechargeable-fan-2', $second->slug);

        $first->update(['name' => 'Rechargeable Table Fan']);
        $this->assertSame('rechargeable-fan', $first->fresh()->slug, 'A rename never changes the web address.');
    }

    public function test_staff_see_the_slug_and_can_correct_it_but_never_to_one_in_use(): void
    {
        $first = $this->product('Rechargeable Fan', 'FAN-1');
        $second = $this->product('Rechargeable Fan', 'FAN-2');

        Livewire::test(EditProduct::class, ['record' => $second->getKey()])
            ->assertFormSet(['slug' => 'rechargeable-fan-2'])
            ->fillForm(['slug' => 'rechargeable-fan'])
            ->call('save')
            ->assertHasFormErrors(['slug' => 'unique']);

        Livewire::test(EditProduct::class, ['record' => $second->getKey()])
            ->fillForm(['slug' => 'rechargeable fan!'])
            ->call('save')
            ->assertHasFormErrors(['slug' => 'regex']);

        Livewire::test(EditProduct::class, ['record' => $second->getKey()])
            ->fillForm(['slug' => 'rechargeable-fan-black'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('rechargeable-fan-black', $second->fresh()->slug);
        $this->assertSame('rechargeable-fan', $first->fresh()->slug);
    }

    private function product(string $name, string $sku): Product
    {
        return Product::query()->create([
            'name' => $name, 'category_id' => $this->category->getKey(), 'sku' => $sku, 'price' => 100, 'sale_price' => 100,
            'cost_price' => 60, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
    }
}
