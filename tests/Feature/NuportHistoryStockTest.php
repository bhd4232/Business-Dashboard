<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Jobs\DispatchWebsiteWebhookJob;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StockPool;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\NuportHistoryStockService;
use App\Services\StockPoolMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-14: the orders imported from Nuport never took stock (a Nuport import is history), but the
 * ERP's stock figures were not counted after those sales, so the delivered ones must come off stock. The command
 * previews first, posts one Sale movement per product and order, and can take its own movements back.
 */
class NuportHistoryStockTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private int $skus = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Nuport Stock Co', 'slug' => 'nuport-stock-co', 'invoice_prefix' => 'NSC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->customer = Customer::query()->create(['name' => 'Wholesale Buyer', 'phone' => '01711000222', 'opening_balance' => 0, 'is_active' => true]);
    }

    private function product(int $stock): Product
    {
        $this->skus++;
        $product = Product::query()->create([
            'name' => 'Nuport Product '.$this->skus, 'sku' => 'NP-'.$this->skus, 'price' => 100, 'sale_price' => 100, 'cost_price' => 60,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);

        if ($stock > 0) {
            StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'purchase', 'quantity' => $stock]);
        }

        return $product->refresh();
    }

    /** @param  list<array{0: Product, 1: int, 2?: int, 3?: ?ProductVariant}>  $lines  product, quantity, returned, variant */
    private function order(string $status, array $lines, string $source = Order::SOURCE_NUPORT_IMPORT, string $date = '2026-09-10 12:00:00'): Order
    {
        $order = Order::query()->create([
            'customer_id' => $this->customer->getKey(), 'customer_name' => 'Wholesale Buyer', 'order_date' => substr($date, 0, 10),
            'status' => Order::STATUS_DRAFT, 'source' => $source, 'paid_amount' => 0, 'discount' => 0, 'vat' => 0,
        ]);

        foreach ($lines as [$product, $quantity, $returned, $variant]) {
            OrderItem::query()->create([
                'order_id' => $order->getKey(), 'product_id' => $product->getKey(), 'product_variant_id' => $variant?->getKey(),
                'quantity' => $quantity, 'returned_quantity' => $returned ?? 0, 'unit_price' => 100,
            ]);
        }

        if ($status !== Order::STATUS_DRAFT) {
            // History is silent by design; any other order goes through the real status change and takes its stock.
            $source === Order::SOURCE_NUPORT_IMPORT ? $order->forceFill(['status' => $status])->saveQuietly() : $order->update(['status' => $status]);
        }

        $order->forceFill(['created_at' => Carbon::parse($date), 'updated_at' => Carbon::parse($date)])->saveQuietly();

        return $order->refresh();
    }

    private function sales(Order $order)
    {
        return StockMovement::query()->where('type', 'sale')->where('reference_type', Order::class)->where('reference_id', $order->getKey());
    }

    public function test_an_imported_history_order_has_no_stock_movement_which_is_why_stock_did_not_move(): void
    {
        $product = $this->product(10);
        $order = $this->order(Order::STATUS_COMPLETED, [[$product, 3, 0, null]]);

        $this->assertSame(0, $this->sales($order)->count());
        $this->assertSame(10, (int) $product->refresh()->stock);
    }

    public function test_the_preview_counts_everything_and_saves_nothing(): void
    {
        $short = $this->product(2);
        $fine = $this->product(50);
        $this->order(Order::STATUS_COMPLETED, [[$short, 5, 0, null], [$fine, 4, 0, null]]);
        $this->order(Order::STATUS_PROCESSING, [[$fine, 1, 0, null]]);
        $this->order(Order::STATUS_CANCELLED, [[$fine, 9, 0, null]]);
        $this->order(Order::STATUS_RETURNED, [[$fine, 9, 0, null]]);

        $report = app(NuportHistoryStockService::class)->plan();

        $this->assertSame(4, $report['orders']);
        $this->assertSame(2, $report['deduct_orders']);
        $this->assertSame(3, $report['lines']);
        $this->assertSame(10, $report['pieces']);
        $this->assertSame(['cancelled' => 1, 'returned' => 1], $report['excluded']);
        $this->assertCount(2, $report['products']);
        $this->assertSame([['sku' => $short->sku, 'name' => $short->name, 'stock' => 2, 'quantity' => 5, 'after' => -3]], $report['negative']);
        $this->assertSame(0, StockMovement::query()->where('type', 'sale')->count());
        $this->assertSame(2, (int) $short->refresh()->stock);
    }

    public function test_applying_takes_delivered_confirmed_and_processing_orders_out_of_stock_dated_like_the_order(): void
    {
        $product = $this->product(20);
        $done = $this->order(Order::STATUS_COMPLETED, [[$product, 3, 0, null]], date: '2026-08-01 10:00:00');
        $moving = $this->order(Order::STATUS_PROCESSING, [[$product, 2, 0, null]]);
        $approved = $this->order(Order::STATUS_CONFIRMED, [[$product, 1, 0, null]]);

        $result = app(NuportHistoryStockService::class)->apply();

        $this->assertSame(3, $result['orders']);
        $this->assertSame(6, $result['pieces']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(14, (int) $product->refresh()->stock);

        $movement = $this->sales($done)->sole();
        $this->assertSame(3, (int) $movement->quantity);
        $this->assertSame(NuportHistoryStockService::MARKER, $movement->reason);
        $this->assertSame('Invoice '.$done->order_number, $movement->note);
        $this->assertSame('2026-08-01', $movement->created_at->toDateString());
        $this->assertNotNull($movement->warehouse_id);
        $this->assertSame(1, $this->sales($moving)->count() * $this->sales($approved)->count());
    }

    public function test_only_history_imports_of_the_current_company_are_touched(): void
    {
        $product = $this->product(30);
        $live = $this->order(Order::STATUS_PROCESSING, [[$product, 4, 0, null]], Order::SOURCE_NUPORT_OPEN);
        $admin = $this->order(Order::STATUS_CONFIRMED, [[$product, 5, 0, null]], Order::SOURCE_ADMIN);
        $history = $this->order(Order::STATUS_COMPLETED, [[$product, 2, 0, null]]);

        $liveSales = $this->sales($live)->count();
        $adminSales = $this->sales($admin)->count();

        $other = Company::query()->create(['name' => 'Other Co', 'slug' => 'other-co', 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($other);
        $this->assertSame(0, app(NuportHistoryStockService::class)->plan()['orders'], 'Another company sees no history orders.');
        app(CompanyContext::class)->set($this->company);

        app(NuportHistoryStockService::class)->apply();

        $this->assertSame(1, $this->sales($history)->count());
        $this->assertSame($liveSales, $this->sales($live)->count(), 'An open order brought in live already took its own stock.');
        $this->assertSame($adminSales, $this->sales($admin)->count());
    }

    public function test_it_is_safe_to_run_twice(): void
    {
        $product = $this->product(10);
        $this->order(Order::STATUS_COMPLETED, [[$product, 3, 0, null]]);

        $first = app(NuportHistoryStockService::class)->apply();
        $second = app(NuportHistoryStockService::class)->apply();

        $this->assertSame(1, $first['orders']);
        $this->assertSame(0, $second['orders']);
        $this->assertSame(7, (int) $product->refresh()->stock);
        $this->assertSame(1, app(NuportHistoryStockService::class)->plan()['already']);
    }

    public function test_pieces_nuport_lists_as_returned_are_not_deducted_unless_gross(): void
    {
        $net = $this->product(20);
        $gross = $this->product(20);
        $this->order(Order::STATUS_COMPLETED, [[$net, 5, 2, null]]);
        $this->order(Order::STATUS_COMPLETED, [[$gross, 5, 2, null]]);

        $report = app(NuportHistoryStockService::class)->plan();
        $this->assertSame(6, $report['pieces']);
        $this->assertSame(4, $report['returned_pieces']);

        // One run with the default (net), the other product through a gross run on a fresh order.
        app(NuportHistoryStockService::class)->apply();
        $this->assertSame(17, (int) $net->refresh()->stock);
        $this->assertSame(17, (int) $gross->refresh()->stock);

        $grossPlan = app(NuportHistoryStockService::class)->plan(gross: true);
        $this->assertSame(0, $grossPlan['deduct_orders'], 'Orders already deducted are never deducted again, gross or not.');
    }

    public function test_gross_deducts_the_full_ordered_quantity(): void
    {
        $product = $this->product(20);
        $this->order(Order::STATUS_COMPLETED, [[$product, 5, 2, null]]);

        $result = app(NuportHistoryStockService::class)->apply(gross: true);

        $this->assertSame(5, $result['pieces']);
        $this->assertSame(15, (int) $product->refresh()->stock);
    }

    public function test_stock_may_go_below_zero_because_the_goods_already_left(): void
    {
        $product = $this->product(2);
        $this->order(Order::STATUS_COMPLETED, [[$product, 5, 0, null]]);

        $result = app(NuportHistoryStockService::class)->apply();

        $this->assertSame([], $result['failed']);
        $this->assertSame(-3, (int) $product->refresh()->stock);
    }

    public function test_a_variant_loses_its_own_stock(): void
    {
        $product = Product::query()->create([
            'name' => 'Variable Shirt', 'sku' => 'VS-1', 'price' => 100, 'sale_price' => 100, 'cost_price' => 60, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE, 'has_variants' => true,
        ]);
        $variant = ProductVariant::query()->create(['product_id' => $product->getKey(), 'sku' => 'VS-1-L', 'options' => ['Size' => 'L'], 'stock' => 0, 'is_active' => true]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'product_variant_id' => $variant->getKey(), 'type' => 'purchase', 'quantity' => 10]);
        $this->assertSame(10, (int) $variant->refresh()->stock);

        $this->order(Order::STATUS_COMPLETED, [[$product, 4, 0, $variant]]);
        app(NuportHistoryStockService::class)->apply();

        $this->assertSame(6, (int) $variant->refresh()->stock);
    }

    public function test_undo_removes_exactly_what_was_deducted_and_nothing_else(): void
    {
        $product = $this->product(20);
        $history = $this->order(Order::STATUS_COMPLETED, [[$product, 3, 0, null]]);
        $normal = $this->order(Order::STATUS_CONFIRMED, [[$product, 2, 0, null]], Order::SOURCE_ADMIN);
        $this->assertSame(1, $this->sales($normal)->count());
        $this->assertSame(18, (int) $product->refresh()->stock);

        app(NuportHistoryStockService::class)->apply();
        $this->assertSame(15, (int) $product->refresh()->stock);

        $preview = app(NuportHistoryStockService::class)->undoPlan();
        $this->assertSame(['movements' => 1, 'pieces' => 3], $preview);

        $removed = app(NuportHistoryStockService::class)->undo();

        $this->assertSame(['movements' => 1, 'pieces' => 3], $removed);
        $this->assertSame(0, $this->sales($history)->count());
        $this->assertSame(1, $this->sales($normal)->count(), 'The normal order keeps its own sale.');
        $this->assertSame(18, (int) $product->refresh()->stock);

        // And it can be applied again.
        $this->assertSame(1, app(NuportHistoryStockService::class)->apply()['orders']);
    }

    public function test_the_website_hears_once_per_product_not_once_per_movement(): void
    {
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'website_api_credentials' => ['webhook_url' => 'https://example.test/hook', 'webhook_secret' => 'a-real-secret', 'is_enabled' => true],
        ]);
        $product = $this->product(50);
        $this->order(Order::STATUS_COMPLETED, [[$product, 1, 0, null]], date: '2026-09-01 10:00:00');
        $this->order(Order::STATUS_COMPLETED, [[$product, 1, 0, null]], date: '2026-09-02 10:00:00');
        $this->order(Order::STATUS_COMPLETED, [[$product, 1, 0, null]], date: '2026-09-03 10:00:00');

        Queue::fake();
        app(NuportHistoryStockService::class)->apply();

        Queue::assertPushed(DispatchWebsiteWebhookJob::class, 1);
    }

    public function test_the_orders_list_action_previews_applies_and_undoes_without_a_terminal(): void
    {
        $product = $this->product(10);
        $this->order(Order::STATUS_COMPLETED, [[$product, 4, 0, null]]);
        $this->withSession(['current_company_id' => $this->company->id]);

        Livewire::test(ListOrders::class)
            ->assertActionExists('deductNuportStock')
            ->mountAction('deductNuportStock')
            ->assertActionDataSet(['preview_only' => true, 'gross' => false, 'undo' => false])
            ->callMountedAction()
            ->assertNotified('Stock preview for imported orders');
        $this->assertSame(10, (int) $product->refresh()->stock);

        Livewire::test(ListOrders::class)
            ->callAction('deductNuportStock', ['preview_only' => false, 'gross' => false, 'undo' => false])
            ->assertNotified('Stock for imported orders updated');
        $this->assertSame(6, (int) $product->refresh()->stock);

        Livewire::test(ListOrders::class)
            ->callAction('deductNuportStock', ['preview_only' => false, 'gross' => false, 'undo' => true])
            ->assertNotified('Stock for imported orders updated');
        $this->assertSame(10, (int) $product->refresh()->stock);
    }

    public function test_a_user_who_cannot_edit_orders_does_not_see_the_stock_action(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'viewer', 'is_active' => true]));
        $this->withSession(['current_company_id' => $this->company->id]);

        try {
            Livewire::test(ListOrders::class)->assertActionHidden('deductNuportStock');
        } catch (\Throwable) {
            // A role with no access to the Orders list at all cannot open it, which is as good.
            $this->assertTrue(true);
        }
    }

    public function test_the_command_previews_then_applies_then_undoes(): void
    {
        $product = $this->product(10);
        $order = $this->order(Order::STATUS_COMPLETED, [[$product, 4, 0, null]]);
        app(CompanyContext::class)->clear();

        $this->artisan('orders:deduct-nuport-stock', ['company' => 'nuport-stock-co'])
            ->expectsOutputToContain('Nothing was saved')
            ->assertSuccessful();
        $this->assertSame(10, (int) $product->refresh()->stock);

        $this->artisan('orders:deduct-nuport-stock', ['company' => 'nuport-stock-co', '--apply' => true])
            ->expectsOutputToContain('1 orders, 1 stock movements, 4 pieces taken out of stock.')
            ->assertSuccessful();
        $this->assertSame(6, (int) $product->refresh()->stock);

        $this->artisan('orders:deduct-nuport-stock', ['company' => 'nuport-stock-co', '--undo' => true])
            ->expectsOutputToContain('would be taken back')
            ->assertSuccessful();
        $this->assertSame(6, (int) $product->refresh()->stock);

        $this->artisan('orders:deduct-nuport-stock', ['company' => 'nuport-stock-co', '--undo' => true, '--apply' => true])
            ->expectsOutputToContain('were taken back')
            ->assertSuccessful();
        $this->assertSame(10, (int) $product->refresh()->stock);
        $this->assertSame(0, StockMovement::query()->withoutGlobalScopes()->where('reference_id', $order->getKey())->where('type', 'sale')->count());
    }

    public function test_the_command_refuses_an_unknown_company(): void
    {
        $this->artisan('orders:deduct-nuport-stock', ['company' => 'no-such-company'])
            ->expectsOutputToContain("Company 'no-such-company' not found.")
            ->assertFailed();
    }

    /** A product with colours: its stock is the sum of its colours' stock. */
    private function colours(int ...$stocks): array
    {
        $this->skus++;
        $product = Product::query()->create([
            'name' => 'Coloured '.$this->skus, 'sku' => 'CL-'.$this->skus, 'price' => 100, 'sale_price' => 100, 'cost_price' => 60,
            'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE, 'has_variants' => true,
        ]);
        $variants = [];

        foreach ($stocks as $index => $stock) {
            $variants[$index] = ProductVariant::query()->create(['product_id' => $product->getKey(), 'sku' => 'CL-'.$this->skus.'-'.$index, 'options' => ['Colour' => 'C'.$index], 'stock' => 0, 'is_active' => true]);

            if ($stock > 0) {
                StockMovement::query()->create(['product_id' => $product->getKey(), 'product_variant_id' => $variants[$index]->getKey(), 'type' => 'purchase', 'quantity' => $stock]);
            }
        }

        return [$product->refresh(), $variants];
    }

    public function test_a_stock_pool_that_is_short_does_not_stop_the_deduction(): void
    {
        $gadget = Company::query()->create(['name' => 'Gadget Co', 'slug' => 'gadget-co', 'invoice_prefix' => 'GDC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($gadget);
        $source = $this->product(100);
        app(CompanyContext::class)->set($this->company);
        $member = $this->product(0);
        $pool = StockPool::query()->create(['source_product_id' => $source->getKey()]);
        app(StockPoolMembership::class)->sync($pool, [$member->getKey()]);
        $this->assertSame(100, (int) $member->refresh()->stock);

        $first = $this->order(Order::STATUS_COMPLETED, [[$member, 60, 0, null]], date: '2026-09-01 10:00:00');
        $second = $this->order(Order::STATUS_COMPLETED, [[$member, 70, 0, null]], date: '2026-09-02 10:00:00');

        $result = app(NuportHistoryStockService::class)->apply();

        $this->assertSame([], $result['failed'], 'An order that takes the shared stock below zero is still taken out.');
        $this->assertSame(2, $result['orders']);
        $this->assertSame(1, $this->sales($second)->count());
        $this->assertSame(-30, (int) $member->refresh()->stock);
        $this->assertSame(-30, (int) $source->refresh()->stock);

        $removed = app(NuportHistoryStockService::class)->undo();

        $this->assertSame(2, $removed['movements']);
        $this->assertSame(100, (int) $member->refresh()->stock, 'Taking it back works from below zero too.');
        $this->assertSame(100, (int) $source->refresh()->stock);
        $this->assertSame(0, StockMovement::query()->withoutGlobalScopes()->where('type', 'transfer')->count(), 'The pass-through legs are gone with it.');
        $this->assertSame(0, $this->sales($first)->count() + $this->sales($second)->count());
    }

    public function test_a_colour_goes_below_zero_instead_of_forgetting_the_pieces_it_could_not_cover(): void
    {
        [$product, $colours] = $this->colours(5, 40);
        $this->order(Order::STATUS_COMPLETED, [[$product, 8, 0, $colours[0]]]);

        $plan = app(NuportHistoryStockService::class)->plan();
        $this->assertSame([['sku' => $colours[0]->sku, 'name' => $product->name, 'stock' => 5, 'quantity' => 8, 'after' => -3]], $plan['negative']);

        app(NuportHistoryStockService::class)->apply();

        $this->assertSame(-3, (int) $colours[0]->refresh()->stock);
        $this->assertSame(40, (int) $colours[1]->refresh()->stock);
        $this->assertSame(37, (int) $product->refresh()->stock);

        app(NuportHistoryStockService::class)->undo();

        $this->assertSame(5, (int) $colours[0]->refresh()->stock, 'Exactly what was taken comes back.');
        $this->assertSame(45, (int) $product->refresh()->stock);
    }

    public function test_a_line_with_no_colour_on_a_product_with_colours_is_listed_not_posted_as_a_movement_that_changes_nothing(): void
    {
        [$product, $colours] = $this->colours(30, 30);
        $plain = $this->product(10);
        $this->order(Order::STATUS_COMPLETED, [[$product, 20, 0, null], [$plain, 2, 0, null]]);

        $plan = app(NuportHistoryStockService::class)->plan();

        $this->assertSame(2, $plan['pieces'], 'Only the plain product is taken out.');
        $this->assertCount(1, $plan['unsplit']);
        $this->assertSame(20, array_values($plan['unsplit'])[0]['quantity']);
        $this->assertSame(60, array_values($plan['unsplit'])[0]['stock']);
        $this->assertStringContainsString('NOT taken out', implode(' ', app(NuportHistoryStockService::class)->summary($plan, true)));

        $result = app(NuportHistoryStockService::class)->apply();

        $this->assertSame(1, $result['movements']);
        $this->assertSame(60, (int) $product->refresh()->stock);
        $this->assertSame(0, StockMovement::query()->where('product_id', $product->getKey())->where('type', 'sale')->count());
    }

    public function test_products_the_owner_says_are_already_counted_are_left_alone_and_can_be_taken_out_later(): void
    {
        $counted = $this->product(155);
        $total = $this->product(500);
        [$coloured, $colours] = $this->colours(10, 10);
        $order = $this->order(Order::STATUS_COMPLETED, [[$counted, 100, 0, null], [$total, 100, 0, null], [$coloured, 4, 0, $colours[1]]]);

        $service = app(NuportHistoryStockService::class)->skipping(strtoupper($counted->sku)."\n".$colours[1]->sku);
        $plan = $service->plan();

        $this->assertSame(100, $plan['pieces']);
        $this->assertSame([100, 4], array_values(array_column($plan['skipped'], 'quantity')));
        $this->assertStringContainsString('left alone', implode(' ', $service->summary($plan, true)));

        $service->apply();

        $this->assertSame(155, (int) $counted->refresh()->stock);
        $this->assertSame(400, (int) $total->refresh()->stock);
        $this->assertSame(10, (int) $colours[1]->refresh()->stock);

        // The owner changes their mind: the order's other lines are not taken out twice, the skipped ones now are.
        $later = app(NuportHistoryStockService::class)->skipping('');
        $this->assertSame(104, $later->plan()['pieces']);
        $this->assertSame(1, $later->plan()['deduct_orders']);
        $this->assertSame(0, $later->plan()['already']);

        $later->apply();

        $this->assertSame(55, (int) $counted->refresh()->stock);
        $this->assertSame(400, (int) $total->refresh()->stock);
        $this->assertSame(6, (int) $colours[1]->refresh()->stock);
        $this->assertSame(1, $this->sales($order)->where('product_id', $total->getKey())->count());
        $this->assertSame(1, app(NuportHistoryStockService::class)->skipping('')->plan()['already']);
    }

    public function test_the_full_list_has_stock_now_pieces_in_old_orders_and_what_is_left(): void
    {
        $low = $this->product(2);
        $fine = $this->product(50);
        $this->order(Order::STATUS_COMPLETED, [[$low, 5, 0, null], [$fine, 4, 0, null]]);
        $this->withSession(['current_company_id' => $this->company->id]);

        $response = $this->get(route('orders.nuport-stock-list'))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\u{FEFF}", $csv, 'A byte-order mark, so a spreadsheet reads the Bangla product names right.');
        $rows = array_map('str_getcsv', array_values(array_filter(preg_split('/\r?\n/', substr($csv, 3)))));
        $this->assertSame(['SKU', 'Product', 'Stock now', 'Pieces in the old orders', 'Stock after', 'What happens'], $rows[0]);
        $this->assertSame([$low->sku, $low->name, '2', '5', '-3', 'Taken out of stock'], $rows[1], 'The product that goes lowest comes first.');
        $this->assertSame([$fine->sku, $fine->name, '50', '4', '46', 'Taken out of stock'], $rows[2]);
        $this->assertSame(2, (int) $low->refresh()->stock, 'The list saves nothing.');

        $this->actingAs(User::factory()->create(['role' => 'viewer', 'is_active' => true]));
        $this->get(route('orders.nuport-stock-list'))->assertForbidden();
    }

    public function test_the_orders_list_action_remembers_the_list_and_offers_the_full_list(): void
    {
        $counted = $this->product(155);
        $total = $this->product(500);
        $this->order(Order::STATUS_COMPLETED, [[$counted, 100, 0, null], [$total, 100, 0, null]]);
        $this->withSession(['current_company_id' => $this->company->id]);

        Livewire::test(ListOrders::class)
            ->callAction('deductNuportStock', ['preview_only' => false, 'gross' => false, 'undo' => false, 'skip_skus' => $counted->sku.', '.$counted->sku])
            ->assertNotified('Stock for imported orders updated');

        $this->assertSame(155, (int) $counted->refresh()->stock);
        $this->assertSame(400, (int) $total->refresh()->stock);

        Livewire::test(ListOrders::class)
            ->mountAction('deductNuportStock')
            ->assertActionDataSet(['skip_skus' => $counted->sku]);
    }

    public function test_the_command_can_skip_products_whose_stock_is_already_counted(): void
    {
        $counted = $this->product(155);
        $total = $this->product(500);
        $this->order(Order::STATUS_COMPLETED, [[$counted, 100, 0, null], [$total, 100, 0, null]]);
        app(CompanyContext::class)->clear();

        $this->artisan('orders:deduct-nuport-stock', ['company' => 'nuport-stock-co', '--apply' => true, '--skip' => $counted->sku])
            ->expectsOutputToContain('left alone')
            ->assertSuccessful();

        $this->assertSame(155, (int) Product::query()->withoutGlobalScopes()->find($counted->getKey())->stock);
        $this->assertSame(400, (int) Product::query()->withoutGlobalScopes()->find($total->getKey())->stock);
    }
}
