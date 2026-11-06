<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Support\OrderListData;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-06 (design approved): the Orders list shows four cards above the table, two-line cells
 * (invoice + date, customer + phone, total + what is owed, delivery + tracking) and one next-step button per row.
 */
class OrderListRedesignTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'List Co', 'slug' => 'list-co', 'invoice_prefix' => 'LST',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $this->company->id]);
    }

    private function order(string $status, string $delivery = CourierBooking::STATUS_NOT_BOOKED, array $extra = []): Order
    {
        $customer = Customer::query()->create(['name' => 'Rahim Uddin', 'phone' => '01711234567', 'opening_balance' => 0, 'is_active' => true]);

        $order = Order::query()->create(array_merge([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'status' => Order::STATUS_DRAFT,
            'source' => Order::SOURCE_ADMIN,
        ], $extra));
        $order->forceFill(['status' => $status, 'delivery_status' => $delivery])->saveQuietly();

        return $order->refresh();
    }

    private function book(Order $order, string $status, string $tracking): CourierBooking
    {
        $provider = CourierProvider::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'slug' => 'pathao'],
            ['name' => 'Pathao', 'driver' => CourierProvider::DRIVER_MANUAL, 'is_active' => true],
        );

        return CourierBooking::query()->create([
            'company_id' => $this->company->id, 'order_id' => $order->id, 'courier_provider_id' => $provider->id,
            'status' => $status, 'tracking_id' => $tracking, 'recipient_name' => 'Rahim', 'recipient_phone' => '01711234567',
            'recipient_address' => 'Dhaka', 'cod_amount' => 0, 'booked_at' => now(),
        ]);
    }

    public function test_the_four_cards_count_what_needs_attention(): void
    {
        $this->order(Order::STATUS_PROCESSING);
        $this->order(Order::STATUS_CONFIRMED);
        $this->order(Order::STATUS_DRAFT);
        $moving = $this->order(Order::STATUS_PROCESSING, CourierBooking::STATUS_IN_TRANSIT);
        $this->book($moving, CourierBooking::STATUS_IN_TRANSIT, 'PT-1');
        $this->order(Order::STATUS_RETURNED, CourierBooking::STATUS_RETURNED);

        $cards = collect(OrderListData::cards())->keyBy('key');

        $this->assertSame('2', $cards['not_booked']['value'], 'only open orders with no courier are waiting');
        $this->assertSame('1', $cards['in_transit']['value']);
        $this->assertSame('1', $cards['returned']['value']);
        $this->assertSame(4, collect($cards)->count());
        $this->assertSame(2, OrderListData::notBookedCount());
    }

    public function test_cards_and_subheading_are_drawn_on_the_page(): void
    {
        $this->order(Order::STATUS_PROCESSING);

        Livewire::test(ListOrders::class)
            ->assertSee('Not booked yet')
            ->assertSee('Due to collect')
            ->assertSee('Returned this month')
            ->assertSee('1 orders · 1 are waiting for a courier booking');
    }

    public function test_a_row_shows_date_phone_items_due_and_tracking(): void
    {
        $order = $this->order(Order::STATUS_PROCESSING, CourierBooking::STATUS_BOOKED);
        $this->book($order, CourierBooking::STATUS_BOOKED, 'PT-40917');

        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$order])
            ->assertSee('Rahim Uddin')
            ->assertSee('01711234567')
            ->assertSee('Pathao · PT-40917')
            ->assertSeeHtml('tel:01711234567');
    }

    public function test_the_phone_and_tracking_are_still_found_by_the_search_box(): void
    {
        $match = $this->order(Order::STATUS_PROCESSING, CourierBooking::STATUS_BOOKED);
        $this->book($match, CourierBooking::STATUS_BOOKED, 'PT-77777');
        $other = $this->order(Order::STATUS_PROCESSING);
        $other->customer->update(['phone' => '01999999999']);

        Livewire::test(ListOrders::class)
            ->searchTable('PT-77777')
            ->assertCanSeeTableRecords([$match])
            ->assertCanNotSeeTableRecords([$other])
            ->searchTable('01999999999')
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$match]);
    }

    public function test_the_row_button_says_what_to_do_next(): void
    {
        $unbooked = $this->order(Order::STATUS_PROCESSING);
        $booked = $this->order(Order::STATUS_PROCESSING, CourierBooking::STATUS_BOOKED);
        $this->book($booked, CourierBooking::STATUS_BOOKED, 'PT-5');
        $done = $this->order(Order::STATUS_COMPLETED, CourierBooking::STATUS_DELIVERED);

        $this->assertSame('book', OrderListData::primaryAction($unbooked->load('latestCourierBooking'), true));
        $this->assertSame('track', OrderListData::primaryAction($booked->load('latestCourierBooking'), false));
        $this->assertSame('open', OrderListData::primaryAction($done->load('latestCourierBooking'), false));

        Livewire::test(ListOrders::class)
            ->assertTableActionVisible('bookCourier', $unbooked)
            ->assertTableActionHidden('bookCourier', $booked)
            ->assertTableActionVisible('openOrder', $done)
            ->assertTableActionHidden('openOrder', $unbooked);
    }

    public function test_the_due_line_and_item_text(): void
    {
        $owing = $this->order(Order::STATUS_PROCESSING);
        $owing->forceFill(['total_amount' => 1000, 'paid_amount' => 400, 'due_amount' => 600])->saveQuietly();
        $paid = $this->order(Order::STATUS_COMPLETED);
        $paid->forceFill(['total_amount' => 1000, 'paid_amount' => 1000, 'due_amount' => 0])->saveQuietly();
        $returned = $this->order(Order::STATUS_RETURNED);

        $this->assertSame('bad', OrderListData::dueLine($owing->refresh())['tone']);
        $this->assertStringContainsString('600', OrderListData::dueLine($owing)['text']);
        $this->assertSame('Paid in full', OrderListData::dueLine($paid->refresh())['text']);
        $this->assertNull(OrderListData::dueLine($returned->refresh()), 'a returned order owes nothing to collect');
        $this->assertSame('', OrderListData::itemsText($owing->load('items.product')));
    }

    public function test_the_phone_card_layout_and_new_columns_exist_in_the_theme(): void
    {
        $theme = file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('.zz-ol-cards', $theme);
        $this->assertStringContainsString('grid-template-areas: "sel num status"', $theme);

        $keys = json_decode(file_get_contents(base_path('lang/bn.json')), true);
        foreach (['Not booked yet', 'Due to collect', 'High risk', ':orders orders · :waiting are waiting for a courier booking'] as $key) {
            $this->assertArrayHasKey($key, $keys);
        }
    }
}
