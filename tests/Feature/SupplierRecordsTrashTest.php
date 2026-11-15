<?php

namespace Tests\Feature;

use App\Filament\Resources\PurchaseReceipts\Pages\TrashedPurchaseReceipts;
use App\Filament\Resources\PurchaseReceipts\PurchaseReceiptResource;
use App\Filament\Resources\SupplierAccountAdjustments\Pages\TrashedSupplierAccountAdjustments;
use App\Filament\Resources\SupplierAccountAdjustments\SupplierAccountAdjustmentResource;
use App\Filament\Resources\SupplierOrders\Pages\TrashedSupplierOrders;
use App\Filament\Resources\SupplierOrders\SupplierOrderResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierAccountAdjustment;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderItem;
use App\Models\User;
use App\Services\SupplierAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Plan T9 (docs/delete-and-trash-plan.md): supplier orders, goods receipts and supplier account entries go
 * to Trash. A receipt or an order in Trash has done what a delete always did (stock released or given back,
 * the supplier account worked out without it); Restore puts both back, or says why it cannot.
 */
class SupplierRecordsTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin);

        $this->supplier = Supplier::query()->create(['name' => 'Shahin Khan', 'opening_balance' => 0, 'is_active' => true]);
        $category = Category::query()->create(['name' => 'Supplier Trash', 'slug' => 'supplier-trash']);
        $this->product = Product::query()->create([
            'name' => 'Love Pearl', 'sku' => 'SKU-LOVE-PEARL', 'unit' => 'pcs', 'cost_price' => 0, 'sale_price' => 100,
            'price' => 100, 'stock' => 0, 'reorder_level' => 0, 'is_active' => true, 'category_id' => $category->id,
        ]);
    }

    private function receipt(int $quantity = 100, float $cost = 80): PurchaseReceipt
    {
        $receipt = PurchaseReceipt::query()->create(['supplier_id' => $this->supplier->id, 'received_on' => '2026-02-05']);
        PurchaseReceiptItem::query()->create([
            'purchase_receipt_id' => $receipt->id, 'product_id' => $this->product->id, 'quantity' => $quantity, 'unit_cost' => $cost,
        ]);

        return $receipt;
    }

    private function order(int $quantity): SupplierOrder
    {
        $order = SupplierOrder::query()->create(['supplier_id' => $this->supplier->id, 'order_date' => '2026-03-05', 'customer_name' => 'Our Customer']);
        SupplierOrderItem::query()->create(['supplier_order_id' => $order->id, 'product_id' => $this->product->id, 'quantity' => $quantity, 'unit_price' => 150]);

        return $order;
    }

    private function balance(): float
    {
        return app(SupplierAccountService::class)->statement($this->supplier->fresh(), now())->balance();
    }

    public function test_a_receipt_in_trash_is_out_of_stock_and_out_of_the_account_and_restore_puts_both_back(): void
    {
        $receipt = $this->receipt(quantity: 100, cost: 80);

        $this->assertSame(100, $this->product->fresh()->stock);
        $this->assertSame(8000.0, $this->balance());

        $receipt->delete();

        $this->assertTrue($receipt->fresh()->trashed());
        $this->assertSame(0, $this->product->fresh()->stock);
        $this->assertSame(0.0, $this->balance());
        $this->assertSame(0, StockMovement::query()->count());
        // The lines are kept, hidden with their receipt.
        $this->assertSame(0, PurchaseReceiptItem::query()->count());
        $this->assertSame(1, PurchaseReceiptItem::withoutGlobalScopes()->count());

        PurchaseReceipt::withTrashed()->findOrFail($receipt->id)->restore();

        $this->assertFalse($receipt->fresh()->trashed());
        $this->assertSame(100, $this->product->fresh()->stock);
        $this->assertSame(8000.0, $this->balance());
        $this->assertSame(1, PurchaseReceiptItem::query()->count());
    }

    public function test_a_receipt_whose_pieces_were_sold_cannot_go_to_trash(): void
    {
        $receipt = $this->receipt(quantity: 50);
        StockMovement::query()->create(['product_id' => $this->product->id, 'type' => 'sale', 'quantity' => 40, 'reference_type' => Product::class, 'reference_id' => $this->product->id]);

        try {
            $receipt->delete();
            $this->fail('The delete should have been refused.');
        } catch (ValidationException) {
            // Refused, as before: nothing is deleted and no stock moved.
        }

        $this->assertFalse($receipt->fresh()->trashed());
        $this->assertSame(10, $this->product->fresh()->stock);
    }

    public function test_a_receipt_deleted_permanently_from_trash_leaves_nothing_and_does_not_move_stock_twice(): void
    {
        $receipt = $this->receipt(quantity: 100);
        $receipt->delete();

        PurchaseReceipt::withTrashed()->findOrFail($receipt->id)->forceDelete();

        $this->assertSame(0, PurchaseReceipt::withTrashed()->count());
        $this->assertSame(0, PurchaseReceiptItem::withoutGlobalScopes()->count());
        $this->assertSame(0, $this->product->fresh()->stock);
    }

    public function test_an_order_in_trash_gives_its_pieces_back_and_restore_takes_them_out_again(): void
    {
        $this->receipt(quantity: 100, cost: 80);
        $order = $this->order(30);

        $this->assertSame(70, $this->product->fresh()->stock);
        $this->assertSame(8000.0 - 2400.0, $this->balance());

        $order->delete();

        $this->assertTrue($order->fresh()->trashed());
        $this->assertSame(100, $this->product->fresh()->stock);
        $this->assertSame(8000.0, $this->balance());
        $this->assertSame(0, SupplierOrderItem::query()->count());

        SupplierOrder::withTrashed()->findOrFail($order->id)->restore();

        $this->assertSame(70, $this->product->fresh()->stock);
        $this->assertSame(8000.0 - 2400.0, $this->balance());
        $this->assertSame(1, SupplierOrderItem::query()->count());
    }

    public function test_an_order_cannot_be_restored_when_the_stock_is_no_longer_enough_and_stays_in_trash(): void
    {
        $this->receipt(quantity: 100);
        $order = $this->order(80);
        $order->delete();

        // While the order is in Trash the pieces are sold elsewhere.
        StockMovement::query()->create(['product_id' => $this->product->id, 'type' => 'sale', 'quantity' => 60, 'reference_type' => Product::class, 'reference_id' => $this->product->id]);

        try {
            SupplierOrder::withTrashed()->findOrFail($order->id)->restore();
            $this->fail('The restore should have been refused.');
        } catch (ValidationException) {
            // Refused: the order stays in Trash and stock is untouched.
        }

        $this->assertTrue(SupplierOrder::withTrashed()->findOrFail($order->id)->trashed());
        $this->assertSame(40, $this->product->fresh()->stock);
    }

    public function test_an_order_deleted_permanently_from_trash_leaves_nothing(): void
    {
        $this->receipt(quantity: 100);
        $order = $this->order(30);
        $order->delete();

        SupplierOrder::withTrashed()->findOrFail($order->id)->forceDelete();

        $this->assertSame(0, SupplierOrder::withTrashed()->count());
        $this->assertSame(0, SupplierOrderItem::withoutGlobalScopes()->count());
        $this->assertSame(100, $this->product->fresh()->stock);
    }

    public function test_an_account_entry_in_trash_is_out_of_the_supplier_account_and_restore_puts_it_back(): void
    {
        $entry = SupplierAccountAdjustment::query()->create([
            'supplier_id' => $this->supplier->id, 'type' => SupplierAccountAdjustment::TYPE_CASH, 'amount' => 1000, 'entry_date' => '2026-03-01',
        ]);

        $this->assertSame(-1000.0, $this->balance());

        $entry->delete();
        $this->assertSame(0.0, $this->balance());

        SupplierAccountAdjustment::withTrashed()->findOrFail($entry->id)->restore();
        $this->assertSame(-1000.0, $this->balance());
    }

    public function test_the_trash_pages_list_the_deleted_records_and_restore_from_the_page(): void
    {
        $receipt = $this->receipt(quantity: 100);
        $receipt->delete();

        Livewire::test(TrashedPurchaseReceipts::class)
            ->assertCanSeeTableRecords([PurchaseReceipt::withTrashed()->find($receipt->id)])
            ->callTableAction('restore', PurchaseReceipt::withTrashed()->find($receipt->id));

        $this->assertFalse($receipt->fresh()->trashed());
        $this->assertSame(100, $this->product->fresh()->stock);

        $this->receipt(quantity: 10); // enough stock to take an order from
        $order = $this->order(5);
        $order->delete();

        Livewire::test(TrashedSupplierOrders::class)
            ->assertCanSeeTableRecords([SupplierOrder::withTrashed()->find($order->id)]);

        $entry = SupplierAccountAdjustment::query()->create(['supplier_id' => $this->supplier->id, 'type' => SupplierAccountAdjustment::TYPE_SHIPPING, 'amount' => 50]);
        $entry->delete();

        Livewire::test(TrashedSupplierAccountAdjustments::class)
            ->assertCanSeeTableRecords([SupplierAccountAdjustment::withTrashed()->find($entry->id)]);
    }

    public function test_a_restore_that_the_stock_refuses_shows_the_reason_and_leaves_the_order_in_trash(): void
    {
        $this->receipt(quantity: 100);
        $order = $this->order(80);
        $order->delete();
        StockMovement::query()->create(['product_id' => $this->product->id, 'type' => 'sale', 'quantity' => 60, 'reference_type' => Product::class, 'reference_id' => $this->product->id]);

        Livewire::test(TrashedSupplierOrders::class)
            ->callTableAction('restore', SupplierOrder::withTrashed()->find($order->id));

        $this->assertTrue(SupplierOrder::withTrashed()->findOrFail($order->id)->trashed());
    }

    public function test_a_number_in_trash_is_not_handed_out_again(): void
    {
        $receipt = $this->receipt();
        $order = $this->order(1);
        $order->delete();
        $receipt->delete();

        $this->assertNotSame($receipt->receipt_number, PurchaseReceipt::nextReceiptNumber());
        $this->assertNotSame($order->order_number, SupplierOrder::nextOrderNumber());
    }

    /** @return array<string, array{0: class-string}> */
    public static function resources(): array
    {
        return [
            'supplier orders' => [SupplierOrderResource::class],
            'goods receipts' => [PurchaseReceiptResource::class],
            'account entries' => [SupplierAccountAdjustmentResource::class],
        ];
    }

    #[DataProvider('resources')]
    public function test_someone_without_the_purchasing_delete_permission_sees_no_delete_and_no_trash(string $resource): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));

        $this->assertFalse($resource::canDeleteAny());
        $this->assertFalse($resource::canRestoreAny());
        $this->assertFalse($resource::canForceDeleteAny());
    }

    public function test_replacing_a_workbook_import_removes_the_old_rows_for_good(): void
    {
        $receipt = $this->receipt();
        $receipt->update(['reference' => 'workbook-import']);

        $service = app(\App\Services\SupplierWorkbookImportService::class);
        $method = new \ReflectionMethod($service, 'removePrevious');
        $method->setAccessible(true);
        $method->invoke($service, $this->supplier);

        $this->assertSame(0, PurchaseReceipt::withTrashed()->count());
        $this->assertSame(0, $this->product->fresh()->stock);
    }
}
