<?php

namespace Tests\Feature;

use App\Filament\Resources\Purchases\Pages\CreatePurchase;
use App\Filament\Resources\Purchases\Schemas\PurchaseWizard;
use App\Filament\Resources\Purchases\Support\PurchaseWizardData;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\PurchaseWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-05: "Create purchase" as five short steps (Supplier, Items, Costs, Trade documents, Review),
 * design Option B. The edit page is covered by PurchaseEditPageTest.
 */
class PurchaseCreateWizardTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Product $kettle;

    private Product $fryer;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create(['name' => 'Wizard Co', 'slug' => 'wizard-co', 'invoice_prefix' => 'WZC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);

        $this->supplier = Supplier::query()->create(['name' => 'Shenzhen Hengda Trading', 'is_active' => true]);
        $this->kettle = Product::query()->create(['name' => 'Electric Kettle 1.8L', 'sku' => 'EK-18', 'brand' => 'Hengda', 'price' => 900, 'sale_price' => 900, 'cost_price' => 640, 'stock' => 0, 'is_active' => true]);
        $this->fryer = Product::query()->create(['name' => 'Air Fryer 7.5L', 'sku' => 'AF-75', 'price' => 3000, 'sale_price' => 3000, 'cost_price' => 2350, 'stock' => 0, 'is_active' => true]);
    }

    private function wizard()
    {
        return Livewire::test(CreatePurchase::class);
    }

    public function test_the_page_is_a_wizard_with_five_steps_and_the_extra_actions(): void
    {
        $this->wizard()
            ->assertSuccessful()
            ->assertSee('Supplier')
            ->assertSee('Items')
            ->assertSee('Costs')
            ->assertSee('Trade documents')
            ->assertSee('Review')
            ->assertSee('Save as draft')
            ->assertSee('Create purchase')
            ->assertSee('Create &amp; add another', false);
    }

    public function test_picking_a_product_in_the_search_box_adds_an_item_card(): void
    {
        $component = $this->wizard()->set('data.product_search', $this->kettle->id);

        $items = array_values($component->get('data.items'));

        $this->assertCount(1, $items);
        $this->assertSame($this->kettle->id, (int) $items[0]['product_id']);
        $this->assertSame(1, (int) $items[0]['quantity']);
        $this->assertEquals(640, $items[0]['unit_cost']);
        $this->assertEquals(640, $component->get('data.subtotal'));
        $this->assertNull($component->get('data.product_search'));
    }

    public function test_items_step_needs_at_least_one_product(): void
    {
        $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->goToNextWizardStep()
            ->assertHasNoFormErrors()
            ->goToNextWizardStep()
            ->assertHasFormErrors(['items']);
    }

    public function test_a_full_run_creates_the_draft_purchase_with_totals_and_costs(): void
    {
        $component = $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->goToNextWizardStep()
            ->set('data.product_search', $this->kettle->id)
            ->set('data.product_search', $this->fryer->id);

        $keys = array_keys($component->get('data.items'));
        $component
            ->set("data.items.{$keys[0]}.quantity", 600)
            ->set("data.items.{$keys[1]}.quantity", 400)
            ->goToNextWizardStep()
            ->fillForm(['freight_to_ctg' => 100000, 'duty' => 50000])
            ->goToNextWizardStep()
            ->fillForm(['delivery_terms' => 'FOB Ningbo'])
            ->goToNextWizardStep()
            ->fillForm(['discount' => 1000, 'vat' => 500, 'paid_amount' => 200000])
            ->call('create')
            ->assertHasNoFormErrors();

        $purchase = Purchase::query()->firstOrFail();

        $this->assertSame('draft', $purchase->status);
        $this->assertSame($this->supplier->id, (int) $purchase->supplier_id);
        $this->assertCount(2, $purchase->items);
        // 600 x 640 + 400 x 2350 = 384,000 + 940,000
        $this->assertEquals(1324000, $purchase->subtotal);
        $this->assertEquals(1324000 + 150000 - 1000 + 500, $purchase->total_amount);
        $this->assertEquals(1324000 + 150000 - 1000 + 500 - 200000, $purchase->due_amount);
        $this->assertSame('FOB Ningbo', $purchase->delivery_terms);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_save_as_draft_works_from_the_first_steps_once_everything_needed_is_in(): void
    {
        $component = $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->goToNextWizardStep()
            ->set('data.product_search', $this->kettle->id);

        $component->call('saveAsDraft')->assertHasNoFormErrors();

        $this->assertSame('draft', Purchase::query()->firstOrFail()->status);
    }

    public function test_save_as_draft_without_items_names_the_steps_to_finish(): void
    {
        $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->call('saveAsDraft')
            ->assertHasFormErrors(['items']);

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_creating_at_the_first_import_step_starts_the_flow_without_stock(): void
    {
        $component = $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->goToNextWizardStep()
            ->set('data.product_search', $this->kettle->id);
        $key = array_key_first($component->get('data.items'));

        $component
            ->set("data.items.{$key}.quantity", 25)
            ->goToNextWizardStep()
            ->goToNextWizardStep()
            ->goToNextWizardStep()
            ->fillForm(['status' => Purchase::STATUS_CHINA_PURCHASED])
            ->call('create')
            ->assertHasNoFormErrors();

        $purchase = Purchase::query()->firstOrFail();

        $this->assertSame(Purchase::STATUS_CHINA_PURCHASED, $purchase->status);
        $this->assertSame(0, (int) $this->kettle->fresh()->stock);

        $purchase->update(['status' => Purchase::STATUS_WAREHOUSE_UNLOADED]);
        app(PurchaseWorkflowService::class)
            ->transition($purchase->refresh(), Purchase::STATUS_RECEIVED);

        $this->assertSame(25, (int) $this->kettle->fresh()->stock);
    }

    public function test_a_draft_is_created_without_a_confirmation(): void
    {
        $component = $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->goToNextWizardStep()
            ->set('data.product_search', $this->kettle->id)
            ->goToNextWizardStep()
            ->goToNextWizardStep()
            ->goToNextWizardStep()
            ->callAction('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Purchase::query()->count());
        $this->assertSame('draft', Purchase::query()->firstOrFail()->status);
    }

    public function test_cancel_asks_before_leaving_only_when_something_was_filled_in(): void
    {
        $this->wizard()
            ->mountAction('cancel')
            ->assertSuccessful();

        $this->assertTrue(PurchaseWizardData::hasEntries(['supplier_id' => 5]));
        $this->assertFalse(PurchaseWizardData::hasEntries(['purchase_number' => 'PUR-1', 'items' => []]));
        $this->assertTrue(PurchaseWizardData::hasEntries(['items' => ['a' => ['product_id' => 3, 'quantity' => 1]]]));
        $this->assertTrue(PurchaseWizardData::hasEntries(['duty' => 10]));
    }

    public function test_summary_follows_the_form_rules(): void
    {
        $d = PurchaseWizardData::summary([
            'supplier_id' => $this->supplier->id,
            'purchase_number' => 'PUR-0042',
            'purchase_date' => '2026-11-05',
            'items' => [
                'a' => ['product_id' => $this->kettle->id, 'quantity' => 600, 'unit_cost' => 640],
                'b' => ['product_id' => $this->fryer->id, 'quantity' => 400, 'unit_cost' => 2350],
                'c' => ['product_id' => null, 'quantity' => 9, 'unit_cost' => 9],
            ],
            'freight_to_ctg' => 100000,
            'duty' => 50000,
            'custom_costs' => [['label' => 'Local transport', 'amount' => 8600]],
            'discount' => 16000,
            'vat' => 0,
            'paid_amount' => 1200000,
            'delivery_terms' => 'FOB',
        ]);

        $this->assertSame('Shenzhen Hengda Trading', $d['supplier']);
        $this->assertSame('05 Nov 2026', $d['date']);
        $this->assertSame(2, $d['itemCount']);
        $this->assertSame(1000, $d['pieces']);
        $this->assertSame(3, $d['costLines']);
        $this->assertEquals(1324000 + 158600 - 16000, $d['totalRaw']);
        $this->assertSame(['Port of Loading', 'Port of Discharge'], $d['tradeMissing']);
        $this->assertSame(
            ['Supplier', 'Items', 'Trade documents', 'Review'],
            PurchaseWizardData::stepsWithErrors(['data.items.x.quantity', 'data.supplier_id', 'data.delivery_terms', 'data.discount', 'data.status'])
        );
    }

    public function test_the_review_step_lists_every_step_with_a_change_link(): void
    {
        $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->set('data.product_search', $this->kettle->id)
            ->assertSee('Check and create')
            ->assertSee('Shenzhen Hengda Trading')
            ->assertSee('Electric Kettle 1.8L')
            ->assertSee('CI and PL need')
            ->assertSeeHtml('getSteps()[1]');
    }

    public function test_create_and_add_another_saves_and_starts_a_clean_form(): void
    {
        $component = $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->goToNextWizardStep()
            ->set('data.product_search', $this->kettle->id)
            ->goToNextWizardStep()
            ->goToNextWizardStep()
            ->goToNextWizardStep()
            ->callAction('createAnother')
            ->assertHasNoFormErrors();

        $first = Purchase::query()->firstOrFail();

        $this->assertSame(1, Purchase::query()->count());
        $this->assertEmpty($component->get('data.items'));
        $this->assertNotSame($first->purchase_number, $component->get('data.purchase_number'));
    }

    public function test_cancel_leaves_straight_away_when_nothing_was_filled_in(): void
    {
        $this->wizard()
            ->callAction('cancel')
            ->assertRedirect();
    }

    public function test_the_product_search_matches_name_sku_and_brand_of_active_products_only(): void
    {
        Product::query()->create(['name' => 'Old Toaster', 'sku' => 'OT-1', 'price' => 1, 'sale_price' => 1, 'stock' => 0, 'is_active' => false]);

        $search = new \ReflectionMethod(PurchaseWizard::class, 'searchProducts');
        $run = fn (string $term): array => array_values($search->invoke(null, $term));

        $this->assertCount(1, $run('kettle'));
        $this->assertCount(1, $run('AF-75'));
        $this->assertCount(1, $run('Hengda'));
        $this->assertCount(2, $run(''));
        $this->assertCount(0, $run('toaster'));
        $this->assertCount(0, $run('100%'));
    }

    public function test_a_product_made_in_the_search_pop_up_lands_on_the_list(): void
    {
        $category = Category::query()->create(['name' => 'Kitchen', 'slug' => 'kitchen', 'is_active' => true]);

        $component = $this->wizard()
            ->fillForm(['supplier_id' => $this->supplier->id])
            ->goToNextWizardStep()
            ->callFormComponentAction('items.product_search', 'createOption', [
                'name' => 'Soup Spoon Steel',
                'category_id' => $category->id,
                'sku' => 'SS-02',
                'unit' => 'pcs',
                'cost_price' => 12,
                'sale_price' => 20,
                'stock' => 0,
            ]);

        $product = Product::query()->where('sku', 'SS-02')->firstOrFail();
        $items = array_values($component->get('data.items'));

        $this->assertCount(1, $items);
        $this->assertSame($product->id, (int) $items[0]['product_id']);
        $this->assertEquals(12, $items[0]['unit_cost']);
    }

    public function test_the_supplier_date_and_number_are_live_so_the_review_step_sees_them(): void
    {
        $fields = $this->wizard()->instance()->getSchema('form')->getFlatFields(withHidden: true);

        foreach (['supplier_id', 'purchase_date', 'purchase_number'] as $name) {
            $field = collect($fields)->first(fn ($candidate): bool => $candidate->getName() === $name);
            $this->assertNotNull($field, "{$name} is on the form");
            $this->assertTrue($field->isLive(), "{$name} must be live");
        }
    }
}
