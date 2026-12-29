<?php

namespace Tests\Feature;

use App\Filament\Resources\Purchases\Pages\ViewPurchase;
use App\Filament\Resources\Purchases\RelationManagers\ShipmentsRelationManager;
use App\Http\Middleware\SetAdminLocale;
use App\Models\Container;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReceipt;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\SupplierAccountAdjustment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The purchase section on a phone: every list as cards, money, dates and counts in the screen's language. */
class PurchasePhoneCardsTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $admin->defaultCompany();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey(), SetAdminLocale::SESSION_KEY => 'bn']);

        $this->supplier = Supplier::query()->create(['name' => 'Card Supplier', 'opening_balance' => 0]);
        $this->product = Product::query()->create(['name' => 'Card Lamp', 'sku' => 'CARD-1', 'price' => 100, 'sale_price' => 100, 'stock' => 0]);
    }

    public function test_containers_and_shipments_are_cards_with_translated_states(): void
    {
        $container = Container::query()->create(['container_number' => 'CARD-CONT', 'status' => 'in_transit', 'origin' => 'Guangzhou', 'destination' => 'Chattogram', 'estimated_arrival' => now()->addWeek()]);
        Shipment::query()->create(['tracking_number' => 'CARD-SHIP', 'container_id' => $container->getKey(), 'transport_mode' => 'sea', 'status' => 'in_transit']);

        $this->get('/admin/containers')
            ->assertOk()
            ->assertSee('zz-card-list-page', false)
            ->assertSee('Guangzhou → Chattogram')
            ->assertSee(LocalTime::date($container->estimated_arrival))
            ->assertSee('ট্রানজিটে আছে')
            ->assertDontSee('>in_transit<', false);

        $this->get('/admin/shipments')
            ->assertOk()
            ->assertSee('zz-card-list-page', false)
            ->assertSee('সমুদ্রপথ')
            ->assertSee('ট্রানজিটে আছে')
            ->assertDontSee('>in_transit<', false);
    }

    public function test_the_shipments_on_a_purchase_are_translated_cards(): void
    {
        $purchase = Purchase::query()->create(['supplier_id' => $this->supplier->getKey(), 'purchase_date' => now(), 'status' => 'draft']);
        Shipment::query()->create(['tracking_number' => 'CARD-PV', 'purchase_id' => $purchase->getKey(), 'transport_mode' => 'air', 'status' => 'booked']);
        // A direct Livewire test does not pass the panel's locale middleware.
        app()->setLocale('bn');

        Livewire::test(ShipmentsRelationManager::class, [
            'ownerRecord' => $purchase,
            'pageClass' => ViewPurchase::class,
        ])
            ->assertSee('CARD-PV')
            ->assertSee('zz-project-relation', false)
            ->assertSee('আকাশপথ')
            ->assertSee('বুক হয়েছে')
            ->assertDontSee('Add the shipment and container plan for this draft purchase.');
    }

    public function test_an_active_supplier_says_nothing_about_it_and_counts_in_the_screen_language(): void
    {
        Purchase::query()->create(['supplier_id' => $this->supplier->getKey(), 'purchase_date' => now(), 'status' => 'draft']);
        Supplier::query()->create(['name' => 'Quiet Supplier', 'opening_balance' => 0, 'is_active' => false]);

        $this->get('/admin/purchasing/suppliers')
            ->assertOk()
            ->assertSee('১ টা ক্রয়')
            ->assertDontSee('zz-supplier-card-status-ok', false)
            ->assertDontSee('1 purchase')
            ->assertSee('<span class="zz-supplier-card-status">নিষ্ক্রিয়</span>', false);
    }

    public function test_receipts_and_account_entries_read_in_the_screen_language(): void
    {
        $receipt = PurchaseReceipt::query()->create(['supplier_id' => $this->supplier->getKey(), 'received_on' => now(), 'books_stock' => false, 'is_opening' => false]);
        $receipt->items()->create(['product_id' => $this->product->getKey(), 'quantity' => 12, 'unit_cost' => 450]);
        SupplierAccountAdjustment::query()->create(['supplier_id' => $this->supplier->getKey(), 'entry_date' => now(), 'type' => 'shipping', 'amount' => 3500]);

        $this->get('/admin/purchasing/purchase-receipts')
            ->assertOk()
            ->assertSee('১ লাইন')
            ->assertSee('৳ ৫,৪০০')
            ->assertDontSee('zz-receipt-card-status', false);

        $this->get('/admin/purchasing/supplier-account-adjustments')
            ->assertOk()
            ->assertSee('zz-card-list-page', false)
            ->assertSee('৳ ৩,৫০০');

        // The account stands at what the goods are worth less what we gave: said without a minus sign.
        $this->get('/admin/purchasing/suppliers/'.$this->supplier->getKey())
            ->assertOk()
            ->assertSee('সাপ্লায়ার আমাদের থেকে আর পাবে')
            ->assertSee('৳ ১,৯০০');
    }
}
