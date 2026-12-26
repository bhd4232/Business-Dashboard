<?php

namespace Tests\Feature;

use App\Filament\Resources\Purchases\Pages\ViewPurchase;
use App\Filament\Resources\Purchases\RelationManagers\ShipmentsRelationManager;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-05: the redesigned Purchase page (header card with every action, main column, side cards,
 * phone layout) and its two new actions, Mark as received and Cancel purchase.
 */
class PurchaseViewPageTest extends TestCase
{
    use RefreshDatabase;

    private Purchase $purchase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create(['name' => 'View Co', 'slug' => 'view-co', 'invoice_prefix' => 'VWC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);

        $supplier = Supplier::query()->create(['name' => 'Brightway Trading', 'phone' => '+86 755 8821 4410']);
        $this->product = Product::query()->create(['name' => 'View Earbuds', 'sku' => 'VW-001', 'price' => 900, 'sale_price' => 900, 'stock' => 0]);
        $this->purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'lc_number' => 'LC-42',
            'pi_number' => 'PI-17',
            'duty' => 1200,
            'paid_amount' => 500,
            'note' => 'Keep 20 pcs aside.',
            'product_costs' => [['product_id' => $this->product->id, 'label' => 'Packaging cost', 'amount' => 300]],
        ]);
        PurchaseItem::query()->create(['purchase_id' => $this->purchase->id, 'product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 100, 'damaged_quantity' => 2]);
        $this->purchase->refresh();
    }

    public function test_the_page_shows_the_header_main_column_and_side_cards(): void
    {
        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertSeeHtml('zz-pv-band')
            ->assertSee($this->purchase->purchase_number)
            ->assertSee('Brightway Trading')
            ->assertSee('View Earbuds')
            ->assertSee('Generate PI')
            ->assertSee('Generate CI')
            ->assertSee('Generate PL')
            ->assertSee('Move to China purchased')
            ->assertSee('Import progress')
            ->assertSee('China to BD costs')
            ->assertSee('Duty')
            ->assertSee('Costs after arrival')
            ->assertSee('Packaging cost')
            ->assertSee('Document tracking')
            ->assertSee('LC-42')
            ->assertSee('PI-17')
            ->assertSee('Trade details')
            ->assertSee('Keep 20 pcs aside.')
            ->assertSeeHtml('href="tel:+8675588214410"');
    }

    public function test_the_money_adds_up_and_the_payment_card_shows_paid_and_due(): void
    {
        $total = (float) $this->purchase->total_amount;
        $this->assertSame(2200.0, $total); // 10 × 100 + 1200 duty

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertSee('৳ 2,200')
            ->assertSee('৳ 500')
            ->assertSee('৳ 1,700')
            ->assertSeeHtml('aria-valuenow="23"');
    }

    public function test_a_received_purchase_hides_the_open_actions(): void
    {
        $this->purchase->update(['status' => 'received']);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertDontSee('Move to next step')
            ->assertDontSee('Cancel purchase')
            ->assertSee('Received')
            ->assertSee('Generate PI');
    }

    public function test_moving_to_received_raises_stock_once(): void
    {
        $this->assertSame(0, (int) StockMovement::query()->where('product_id', $this->product->id)->sum('quantity'));

        $this->purchase->update(['status' => Purchase::STATUS_WAREHOUSE_UNLOADED]);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->callAction('advanceStatus')
            ->assertNotified(__('Purchase moved to :status.', ['status' => __('Received')]));

        $this->assertSame('received', $this->purchase->fresh()->status);
        // 10 bought, 2 damaged: only the 8 sellable pcs reach stock.
        $this->assertSame(8, (int) StockMovement::query()->where('product_id', $this->product->id)->sum('quantity'));
    }

    public function test_the_received_step_pop_up_counts_only_sellable_pieces(): void
    {
        $this->purchase->update(['status' => Purchase::STATUS_WAREHOUSE_UNLOADED]);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->mountAction('advanceStatus')
            ->tap(function ($component): void {
                $this->assertSame(
                    'This is the last step: stock goes up by 8 pcs across 1 products in Main Warehouse.',
                    $component->instance()->getMountedAction()->getModalDescription(),
                );
            });
    }

    public function test_receiving_needs_at_least_one_item(): void
    {
        $this->purchase->update(['status' => Purchase::STATUS_WAREHOUSE_UNLOADED]);
        $this->purchase->items()->delete();

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->callAction('advanceStatus');

        $this->assertSame(Purchase::STATUS_WAREHOUSE_UNLOADED, $this->purchase->fresh()->status);
    }

    public function test_at_factory_pickup_the_bank_copy_is_asked_for_and_can_be_skipped(): void
    {
        $this->purchase->update(['status' => Purchase::STATUS_FACTORY_PICKUP]);
        $heading = __('Move this purchase to :status without the LC or TT copy?', ['status' => __('China port shipped')]);

        // Owner 2026-12-26: the pop-up says the copy is missing, offers the upload, and lets the step move.
        $page = Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])->mountAction('advanceStatus');
        $action = $page->instance()->getMountedAction();
        $this->assertSame($heading, $action->getModalHeading());
        $this->assertSame(__('Move without LC / TT copy'), $action->getModalSubmitActionLabel());

        $page->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(Purchase::STATUS_CHINA_PORT_SHIPPED, $this->purchase->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'purchase.bank_copy_skipped', 'auditable_id' => $this->purchase->id]);
    }

    public function test_the_bank_copy_can_be_added_from_the_move_pop_up(): void
    {
        $this->purchase->update(['status' => Purchase::STATUS_FACTORY_PICKUP, 'payment_method_summary' => '100% TT in advance']);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->mountAction('advanceStatus')
            ->callAction('addBankCopy')
            ->assertActionMounted('uploadPaper')
            ->assertSchemaStateSet(['kind' => 'tt_copy']);
        $this->assertSame(Purchase::STATUS_FACTORY_PICKUP, $this->purchase->fresh()->status);

        // With a copy saved, the pop-up is the usual one and nothing is logged as skipped.
        \App\Models\PurchaseAttachment::query()->create([
            'company_id' => $this->purchase->company_id, 'purchase_id' => $this->purchase->id, 'kind' => 'tt_copy',
            'filename' => 'swift.pdf', 'mime' => 'application/pdf', 'size' => 10, 'path' => 'purchase-papers/swift.pdf',
        ]);

        $page = Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])->mountAction('advanceStatus');
        $this->assertSame(__('Move to next step'), $page->instance()->getMountedAction()->getModalSubmitActionLabel());
        $page->callMountedAction();
        $this->assertSame(Purchase::STATUS_CHINA_PORT_SHIPPED, $this->purchase->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'purchase.bank_copy_skipped', 'auditable_id' => $this->purchase->id]);
    }

    public function test_cancel_purchase_cancels_a_draft_and_keeps_its_shipments(): void
    {
        Shipment::query()->create(['purchase_id' => $this->purchase->id, 'tracking_number' => 'YT-1', 'status' => 'planned', 'transport_mode' => 'sea']);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->callAction('cancelPurchase')
            ->assertNotified(__('Purchase cancelled.'));

        $this->assertSame('cancelled', $this->purchase->fresh()->status);
        $this->assertSame(1, $this->purchase->shipments()->count());
        $this->assertSame(0, (int) StockMovement::query()->where('product_id', $this->product->id)->sum('quantity'));
    }

    public function test_received_purchase_cannot_be_cancelled_from_this_page(): void
    {
        $this->purchase->update(['status' => 'received']);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertActionHidden('cancelPurchase')
            ->assertActionHidden('advanceStatus');
    }

    public function test_the_phone_actions_sheet_can_open_the_add_shipment_pop_up(): void
    {
        Livewire::test(ShipmentsRelationManager::class, ['ownerRecord' => $this->purchase, 'pageClass' => ViewPurchase::class])
            ->assertSee('Add shipment plan')
            ->dispatch('zz-purchase-add-shipment')
            ->assertSet('mountedActions.0.name', 'create');
    }

    public function test_ci_and_pl_show_a_lock_until_the_trade_details_are_filled(): void
    {
        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertSeeHtml('zz-pv-lock');

        $this->purchase->update(['delivery_terms' => 'CFR', 'port_of_loading' => 'Shenzhen', 'port_of_discharge' => 'Chattogram']);

        Livewire::test(ViewPurchase::class, ['record' => $this->purchase->getKey()])
            ->assertDontSeeHtml('zz-pv-lock')
            ->assertSee('Chattogram');
    }

    public function test_the_status_history_shows_the_time_in_the_company_timezone(): void
    {
        $this->purchase->statusTransitions()->create([
            'company_id' => $this->purchase->company_id, 'from_status' => 'draft', 'to_status' => 'china_purchased', 'source' => 'workflow',
        ]);
        // A UTC moment (12:28 UTC) is stored and shown in the app's one timezone, Asia/Dhaka (UTC+6).
        $this->purchase->statusTransitions()->update(['created_at' => \Illuminate\Support\Carbon::parse('2026-12-07 12:28:00', 'UTC')]);

        $when = \App\Filament\Resources\Purchases\Support\PurchaseViewData::for($this->purchase->fresh())['history'][0]['when'];

        $this->assertStringContainsString('06:28 PM', $when, 'shown in Bangladesh time, the local style');
    }
}
