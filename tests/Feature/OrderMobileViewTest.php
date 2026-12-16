<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-04: the order page has a phone layout (cards, bottom action bar, "More" sheet) next to the
 * infolist. Both come from the same order and the same page actions.
 */
class OrderMobileViewTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Mobile Co', 'slug' => 'mobile-co', 'invoice_prefix' => 'MOB', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);

        $product = Product::query()->create(['name' => 'Mobile Earbuds', 'sku' => 'MOB-001', 'price' => 900, 'sale_price' => 900, 'stock' => 0]);
        StockMovement::query()->create(['product_id' => $product->id, 'type' => 'opening', 'quantity' => 10]);
        $customer = Customer::query()->create(['name' => 'Mobile Buyer', 'phone' => '01712345678', 'address' => 'Dhaka']);
        $this->order = Order::query()->create(['customer_id' => $customer->id, 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
        OrderItem::query()->create(['order_id' => $this->order->id, 'product_id' => $product->id, 'quantity' => 2, 'unit_price' => 900]);
        $this->order->forceFill(['status' => Order::STATUS_PROCESSING])->save();
        $this->order->refresh();
    }

    public function test_the_phone_layout_shows_the_order_customer_money_and_items(): void
    {
        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
            ->assertSeeHtml('zz-ov-bar')
            ->assertSee($this->order->order_number)
            ->assertSee('Mobile Buyer')
            ->assertSeeHtml('href="tel:01712345678"')
            ->assertSeeHtml('https://wa.me/8801712345678')
            ->assertSee('Mobile Earbuds')
            ->assertSee('৳ 1,800')
            ->assertSee('Grand total');
    }

    public function test_the_wide_layout_has_the_header_two_columns_and_the_stacked_ledgers(): void
    {
        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
            ->assertSeeHtml('zz-og-head')
            ->assertSeeHtml('zz-og-main')
            ->assertSeeHtml('zz-og-side')
            ->assertSeeHtml('zz-od-bar')
            ->assertSeeHtml('zz-ov-relations')
            ->assertSee('Mobile Earbuds')
            ->assertSee('Customer risk score')
            ->assertSee('Weight, costs and profit')
            ->assertSee('Activity');
    }

    public function test_empty_ledgers_are_collapsed_with_a_muted_summary(): void
    {
        $html = Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])->html();
        $normalized = preg_replace('/\s+/', ' ', $html);

        // Payments, costs, extra shipments, samples (2026-11-28) and status history.
        $this->assertSame(5, substr_count($normalized, 'class="zz-ov-ledger"'));
        // The setup creates the order's first status transition, so only
        // Status History is allowed to be open in this otherwise empty order.
        $this->assertSame(1, substr_count($normalized, 'class="zz-ov-ledger" open'));
        $this->assertStringContainsString('No payments', $html);
        $this->assertStringContainsString('No costs', $html);
        $this->assertStringContainsString('No shipments', $html);
        $this->assertStringContainsString('No samples', $html);
        $this->assertStringContainsString('1 change', $html);
    }

    public function test_the_ledgers_are_stacked_and_their_rows_render(): void
    {
        $this->order->payments()->create([
            'type' => OrderPayment::TYPE_ADVANCE,
            'method' => 'cash',
            'amount' => 500,
            'paid_at' => now()->toDateString(),
        ]);
        $this->order->costs()->create([
            'cost_head' => OrderCost::HEAD_OTHER,
            'amount' => 100,
            'note' => 'Test cost',
        ]);

        $html = Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])->html();

        $normalized = preg_replace('/\s+/', ' ', $html);
        $this->assertSame(3, substr_count($normalized, 'class="zz-ov-ledger" open'));
        $this->assertSame(5, substr_count($html, 'class="zz-ov-ledger"'));
        $this->assertStringContainsString('zz-ov-relations', $html);
        $this->assertStringContainsString('zz-ov-ledger-row', $html);
        $this->assertStringContainsString('Test cost', $html);
        $this->assertStringContainsString('৳100 · 1 cost', $html);
        $this->assertStringContainsString('৳500 · 1 payment', $html);
    }

    public function test_the_wide_action_row_has_the_main_actions_and_the_rest_sit_under_the_menu(): void
    {
        $page = Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()]);

        // Row: Book courier, Print, Order summary card, Edit and the main Change status button.
        $head = $page->html();
        $this->assertMatchesRegularExpression('/class="zz-od-bar".*mountAction\(\'bookCourier\'\).*zz-od-pri/s', $head);

        // Not in the row, so under the ⋯ menu.
        $page->assertSeeHtml('zz-od-menu')->assertSee('Order summary card (PDF)');
    }

    public function test_a_reseller_order_shows_the_deposit_and_payment_lines_on_the_wide_layout(): void
    {
        $this->order->forceFill(['reseller_own_courier' => true, 'reseller_parcel_id' => 'PARCEL-77', 'reseller_courier_name' => 'Own Rider'])->save();

        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
            ->assertSee('Reseller\'s own courier')
            ->assertSee('PARCEL-77')
            ->assertSee('Own Rider');
    }

    public function test_the_bottom_bar_and_sheet_carry_the_pages_own_actions(): void
    {
        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
            ->assertSeeHtml("mountAction('changeWorkflowStatus')")
            ->assertSeeHtml("mountAction('orderSummaryCard')")
            ->assertSeeHtml('class="zz-ov-sheet-wrap"')
            ->assertSee('Order actions')
            ->assertSeeHtml('orders/'.$this->order->getKey().'/print');
    }

    public function test_courier_actions_follow_the_booking(): void
    {
        $page = Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()]);
        $page->assertSeeHtml("mountAction('bookCourier')")->assertDontSeeHtml("mountAction('markDelivered')");

        $provider = CourierProvider::query()->create(['name' => 'Mobile Courier', 'driver' => 'steadfast', 'is_active' => true]);
        CourierBooking::query()->create([
            'order_id' => $this->order->id, 'courier_provider_id' => $provider->id, 'status' => CourierBooking::STATUS_BOOKED,
            'tracking_id' => 'MOB-1', 'recipient_name' => 'Mobile Buyer', 'cod_amount' => $this->order->courierCodAmount(),
        ]);

        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
            ->assertSee('MOB-1')
            ->assertSeeHtml("mountAction('markDelivered')")
            ->assertDontSeeHtml("mountAction('bookCourier')");
    }

    public function test_the_header_actions_still_work_from_the_page(): void
    {
        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])
            ->assertActionVisible('changeWorkflowStatus')
            ->assertActionVisible('print');
    }

    public function test_an_order_placed_through_a_reseller_names_the_reseller_company_next_to_the_source(): void
    {
        $reseller = Customer::query()->create(['name' => 'Rafiq Hasan', 'business_name' => 'Rafiq Traders', 'phone' => '01788888888', 'address' => 'Dhaka']);
        $this->order->forceFill(['source' => Order::SOURCE_RESELLER_PORTAL, 'reseller_customer_id' => $reseller->id])->save();

        $page = Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()]);
        $html = $page->html();

        // Once on the phone layout, once on the wide layout, right after the "Reseller portal" chip.
        $this->assertSame(2, substr_count($html, 'Reseller: Rafiq Traders'));
        $this->assertMatchesRegularExpression('/Reseller portal<\/span>\s*(<!--.*?-->\s*)*<span class="zz-o[vd]-chip zz-o[vd]-chip-pri">Reseller: Rafiq Traders/s', $html);

        // A reseller with no company name is shown by their own name.
        $reseller->forceFill(['business_name' => null])->save();
        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])->assertSee('Reseller: Rafiq Hasan');
    }

    public function test_an_order_with_no_reseller_shows_no_reseller_chip(): void
    {
        Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])->assertDontSee('Reseller:');
    }

    public function test_item_lines_show_the_product_photo_or_a_plain_placeholder(): void
    {
        $item = $this->order->items()->firstOrFail();

        // No photo yet: a placeholder on both layouts, never a broken image.
        $page = Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()]);
        $page->assertSeeHtml('zz-ov-thumb-none')->assertSeeHtml('zz-od-thumb-none');

        $item->product->forceFill(['image' => 'products/earbuds.webp'])->save();
        $url = $item->fresh()->imageUrl();
        $this->assertNotNull($url);

        $html = Livewire::test(ViewOrder::class, ['record' => $this->order->getKey()])->html();
        $this->assertSame(1, substr_count($html, 'class="zz-ov-thumb"'));
        $this->assertSame(1, substr_count($html, 'class="zz-od-thumb"'));
        $this->assertStringContainsString('src="'.$url.'"', $html);
        $this->assertStringNotContainsString('zz-ov-thumb-none', $html);
    }

    public function test_a_chosen_variation_photo_wins_over_the_product_photo(): void
    {
        $item = $this->order->items()->firstOrFail();
        $item->product->forceFill(['image' => 'products/main.webp'])->save();
        $variant = $item->product->variants()->create(['sku' => 'MOB-001-RED', 'options' => ['Colour' => 'Red'], 'images' => ['products/red.webp'], 'sale_price' => 900]);
        OrderItem::query()->whereKey($item->id)->update(['product_variant_id' => $variant->id]);

        $this->assertStringContainsString('red.webp', (string) $item->fresh()->imageUrl());
    }
}
