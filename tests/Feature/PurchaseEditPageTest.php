<?php

namespace Tests\Feature;

use App\Filament\Resources\Purchases\Pages\EditPurchase;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\PurchaseWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-05: the Edit purchase page redesigned (top card with live status and totals, item cards, a side
 * column with status / payment / live summary). Field names and saving rules are the same as the old one-page form.
 */
class PurchaseEditPageTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Product $kettle;

    private Product $fryer;

    private Purchase $purchase;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create(['name' => 'Edit Co', 'slug' => 'edit-co', 'invoice_prefix' => 'EDC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);

        $this->supplier = Supplier::query()->create(['name' => 'Shenzhen Hengda Trading', 'is_active' => true]);
        $this->kettle = Product::query()->create(['name' => 'Electric Kettle 1.8L', 'sku' => 'EK-18', 'price' => 900, 'sale_price' => 900, 'cost_price' => 640, 'stock' => 0, 'is_active' => true]);
        $this->fryer = Product::query()->create(['name' => 'Air Fryer 7.5L', 'sku' => 'AF-75', 'price' => 3000, 'sale_price' => 3000, 'cost_price' => 2350, 'stock' => 0, 'is_active' => true]);

        $this->purchase = Purchase::query()->create([
            'supplier_id' => $this->supplier->id,
            'purchase_number' => 'PUR-EDIT-1',
            'purchase_date' => '2026-11-05',
            'status' => 'draft',
            'subtotal' => 6400,
            'total_amount' => 6400,
            'due_amount' => 6400,
        ]);
        $this->purchase->items()->create(['product_id' => $this->kettle->id, 'quantity' => 10, 'unit_cost' => 640, 'subtotal' => 6400]);
    }

    private function edit()
    {
        return Livewire::test(EditPurchase::class, ['record' => $this->purchase->getKey()]);
    }

    public function test_the_edit_page_shows_the_top_card_the_columns_and_the_save_buttons(): void
    {
        $this->edit()
            ->assertSuccessful()
            ->assertSee('PUR-EDIT-1')
            ->assertSee('Shenzhen Hengda Trading')
            ->assertSee('Supplier and date')
            ->assertSee('Products on this purchase')
            ->assertSee('Status')
            ->assertSee('Payment')
            ->assertSee('Save changes')
            ->assertSee('zz-pe-side', false)
            ->assertDontSee('Check and create');
    }

    public function test_the_top_card_and_the_summary_follow_the_form(): void
    {
        $this->edit()
            ->assertSee('Electric Kettle 1.8L')
            ->set('data.paid_amount', 2400)
            ->set('data.discount', 400)
            ->assertSet('data.total_amount', 6000)
            ->assertSet('data.due_amount', 3600)
            ->assertSee('40% paid');
    }

    public function test_changing_a_quantity_updates_the_totals_and_saves(): void
    {
        $component = $this->edit();
        $key = array_key_first($component->get('data.items'));

        $component
            ->set("data.items.{$key}.quantity", 25)
            ->assertSet('data.subtotal', 16000)
            ->assertSet('data.total_amount', 16000)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->purchase->refresh();

        $this->assertEquals(16000, $this->purchase->total_amount);
        $this->assertSame(25, (int) $this->purchase->items()->first()->quantity);
    }

    public function test_the_search_box_adds_a_new_item_card_that_is_saved_on_the_purchase(): void
    {
        $this->edit()
            ->set('data.product_search', $this->fryer->id)
            ->assertSet('data.subtotal', 6400 + 2350)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(2, $this->purchase->items()->count());
        $this->assertTrue($this->purchase->items()->where('product_id', $this->fryer->id)->exists());
        $this->assertEquals(8750, $this->purchase->refresh()->total_amount);
    }

    public function test_receiving_after_saving_the_edit_page_adds_the_stock(): void
    {
        $this->edit()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->purchase->update(['status' => Purchase::STATUS_WAREHOUSE_UNLOADED]);
        app(PurchaseWorkflowService::class)
            ->transition($this->purchase->refresh(), Purchase::STATUS_RECEIVED);

        $this->assertSame('received', $this->purchase->refresh()->status);
        $this->assertSame(10, (int) $this->kettle->refresh()->stock);
    }

    public function test_the_last_product_cannot_be_removed(): void
    {
        $component = $this->edit();
        $key = array_key_first($component->get('data.items'));

        $component
            ->set('data.items', [])
            ->call('save')
            ->assertHasFormErrors(['items']);

        $this->assertSame(1, $this->purchase->items()->count());
        $this->assertNotNull($key);
    }

    public function test_costs_and_trade_fields_still_save(): void
    {
        $this->edit()
            ->set('data.freight_to_ctg', 500)
            ->assertSet('data.total_amount', 6900)
            ->set('data.delivery_terms', 'FOB Ningbo')
            ->set('data.note', 'Check the plug type')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->purchase->refresh();

        $this->assertEquals(6900, $this->purchase->total_amount);
        $this->assertSame('FOB Ningbo', $this->purchase->delivery_terms);
        $this->assertSame('Check the plug type', $this->purchase->note);
    }

    public function test_the_edit_page_gets_its_own_page_class(): void
    {
        $this->assertContains('zz-pe-page', $this->edit()->instance()->getPageClasses());
    }

    public function test_saving_the_edit_page_of_an_unreceived_purchase_puts_nothing_in_stock(): void
    {
        foreach ([Purchase::STATUS_DRAFT, Purchase::STATUS_CHITTAGONG_ARRIVED] as $status) {
            $this->purchase->forceFill(['status' => $status])->saveQuietly();

            $this->edit()->call('save')->assertHasNoFormErrors();

            $this->assertSame($status, $this->purchase->refresh()->status);
            $this->assertSame(0, \App\Models\StockMovement::query()->where('type', 'purchase')->count(), "status {$status}");
            $this->assertSame(0, (int) $this->kettle->refresh()->stock, "status {$status}");
        }
    }
}
