<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\CreateOrder;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\DuplicateOrderService;
use App\Services\ResellerOrderImportService;
use App\Services\ResellerOrderPlacementService;
use App\Services\StorefrontCart;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** The same order placed more than once: not made again where that is certain, marked red where it only looks like it (owner request 2026-12-25). */
class DuplicateOrderTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected Product $lamp;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->buildTeam('dup.example.test');
        $this->settings(['cod_enabled' => true]);
        $this->lamp = $this->product('Lamp', 200);
    }

    // ------------------------------------------------------------ prevent: website

    public function test_the_same_checkout_sent_again_today_gives_back_the_first_order(): void
    {
        $this->checkout()->assertRedirectContains('/checkout/success/');
        $first = Order::query()->sole();

        // Capital letters, spaces and the +88 in front do not make it another order; what the buyer wrote is kept.
        $response = $this->checkout(['name' => '  karim  UDDIN ', 'phone' => '+8801712345678', 'note' => 'Call before you come']);
        $response->assertRedirectContains('/checkout/success/');

        $this->assertSame(1, Order::query()->count());
        $this->assertStringContainsString('Call before you come', (string) $first->fresh()->note);
        $this->assertCount(0, app(StorefrontCart::class)->items($this->company));
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('data-order-repeated', false)->assertSee($first->order_number);
        // Told once: opening the page again is an ordinary thank-you page.
        $this->get($response->headers->get('Location'))->assertOk()->assertDontSee('data-order-repeated', false);
    }

    public function test_something_else_in_it_makes_it_a_new_order(): void
    {
        $this->checkout();
        $this->checkout(['address' => 'Another road, Dhaka']);
        $this->checkout(quantity: 2);
        $this->checkout(['name' => 'Rahim Uddin']);
        $this->checkout(['phone' => '01712345699']);

        $this->assertSame(5, Order::query()->count());
    }

    public function test_the_same_order_tomorrow_or_after_a_cancelled_one_is_taken(): void
    {
        $this->checkout();
        Order::query()->sole()->update(['status' => Order::STATUS_CANCELLED]);
        $this->checkout();
        $this->assertSame(2, Order::query()->count());

        $this->travel(1)->days();
        $this->checkout();
        $this->assertSame(3, Order::query()->count());
    }

    public function test_new_money_is_never_folded_into_an_earlier_order(): void
    {
        $pay = fn (string $trx): array => ['payment_method' => 'manual:'.$this->bkash->getKey(), 'sender_number' => '01999999999', 'trx_id' => $trx];

        $this->checkout($pay('AB12CD34'))->assertSessionHasNoErrors();
        $this->assertSame(1, Order::query()->count());

        // The same payment sent again (a double click, or the page opened again).
        $this->checkout($pay('ab12 cd34'));
        $this->assertSame(1, Order::query()->count());

        // Another payment: the buyer paid twice, so there are two orders and the list marks them.
        $this->checkout($pay('ZZ99YY88'));
        $this->assertSame(2, Order::query()->count());
        $this->assertCount(2, app(DuplicateOrderService::class)->ids($this->company->getKey()));
    }

    public function test_two_clicks_at_the_same_moment_wait_for_each_other(): void
    {
        $lock = Cache::lock('storefront-order:'.$this->company->getKey().':'.sha1('01712345678'), 30);
        $this->assertTrue($lock->get());

        // The first click is still being placed: the second one is asked to wait, and no order is made.
        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        $this->checkout()->assertSessionHasErrors('checkout');
        $this->assertSame(0, Order::query()->count());

        $lock->release();
        $this->checkout()->assertRedirectContains('/checkout/success/');
        $this->assertSame(1, Order::query()->count());
    }

    public function test_an_offer_ordered_twice_is_one_order_and_the_new_password_is_not_lost(): void
    {
        $offer = Offer::query()->create(['company_id' => $this->company->getKey(), 'type' => Offer::TYPE_SINGLE, 'title' => 'Lamp offer', 'status' => Offer::STATUS_PUBLISHED, 'price_mode' => Offer::PRICE_MODE_AUTO_SUM]);
        OfferItem::query()->create(['company_id' => $this->company->getKey(), 'offer_id' => $offer->getKey(), 'product_id' => $this->lamp->getKey(), 'quantity' => 1, 'sort_order' => 0]);
        $send = fn (array $more = []): TestResponse => $this->post('http://dup.example.test/offers/'.$offer->slug.'/checkout', $more + [
            'name' => 'Karim Uddin', 'phone' => '01712345678', 'address' => 'Mirpur, Dhaka', 'quantity' => 1, 'payment_method' => 'cod',
        ]);

        $send();
        $password = session('offer_checkout_password');
        $this->assertNotEmpty($password);
        $second = $send();

        $this->assertSame(1, Order::query()->count());
        $this->assertSame($password, session('offer_checkout_password'));
        $this->get($second->headers->get('Location'))->assertOk()->assertSee('data-order-repeated', false);

        $send(['quantity' => 2]);
        $this->assertSame(2, Order::query()->count());
    }

    public function test_one_company_never_gets_the_order_of_another(): void
    {
        $this->checkout();
        $other = Company::query()->create(['name' => 'Other', 'slug' => 'other', 'domain' => 'other.example.test', 'domain_verified' => true, 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);

        $this->assertNull(app(DuplicateOrderService::class)->repeatOf($other->getKey(), Order::SOURCE_STOREFRONT, $this->buyer(), [['product_id' => $this->lamp->getKey(), 'variant_id' => null, 'quantity' => 1]]));
        $this->assertNotNull(app(DuplicateOrderService::class)->repeatOf($this->company->getKey(), Order::SOURCE_STOREFRONT, $this->buyer(), [['product_id' => $this->lamp->getKey(), 'variant_id' => null, 'quantity' => 1]]));
        $this->assertSame([], app(DuplicateOrderService::class)->ids($other->getKey()));
    }

    // ------------------------------------------------------------ prevent: reseller portal

    public function test_the_portal_asks_before_a_second_order_for_the_same_customer(): void
    {
        $first = $this->place($this->leader);
        $this->asPortal($this->leader);
        $form = ['name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Dhaka, Mirpur 10, Road 5', 'items' => [['product_id' => $this->lamp->getKey(), 'variant_id' => null, 'quantity' => 1, 'price' => 1000]]];

        $page = Livewire::test(CreateOrder::class)
            ->fillForm($form)
            ->assertSee('You may be placing this order twice')
            ->assertSee($first->order_number)
            ->assertSee('This is a separate order')
            ->assertSeeHtml('wire:model="data.separate_order"')
            ->call('create')
            ->assertHasErrors('data.separate_order');
        $this->assertSame(1, Order::query()->count());

        $page->fillForm(['separate_order' => true])->call('create')->assertHasNoErrors();
        $this->assertSame(2, Order::query()->count());

        // They said it is another order, so neither of the two is marked.
        $this->assertSame([], app(DuplicateOrderService::class)->ids($this->company->getKey()));

        // Another phone number, or another product, is not asked about.
        Livewire::test(CreateOrder::class)->fillForm(['phone' => '01877886299'] + $form)->assertDontSee('You may be placing this order twice');
        $fan = $this->product('Fan', 200);
        Livewire::test(CreateOrder::class)
            ->fillForm(['items' => [['product_id' => $fan->getKey(), 'variant_id' => null, 'quantity' => 1, 'price' => 1000]]] + $form)
            ->assertDontSee('You may be placing this order twice');
    }

    public function test_another_resellers_order_for_the_same_customer_is_not_in_the_way(): void
    {
        $this->place($this->leader);

        $this->assertNotNull($this->place($this->member)->getKey());
    }

    public function test_an_uploaded_file_with_the_same_order_twice_is_refused_with_the_row(): void
    {
        $sku = $this->lamp->sku;
        $file = "name,phone,address,sku,quantity,price,order\nKarim,01800000001,\"Mirpur, Dhaka\",{$sku},1,1000,A\n";
        $this->place($this->leader, phone: '01800000001');

        try {
            app(ResellerOrderImportService::class)->import($this->leader, $file);
            $this->fail('The repeated order was taken.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('already has order', collect($exception->errors())->flatten()->implode(' '));
        }

        $this->assertSame(1, Order::query()->count());
    }

    // ------------------------------------------------------------ highlight

    public function test_what_looks_like_a_duplicate_and_what_does_not(): void
    {
        $fan = $this->product('Fan', 200);
        $first = $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $second = $this->bare('KARIM UDDIN', '01712345679', $this->lamp);
        $otherProduct = $this->bare('Karim Uddin', '01712345678', $fan);
        $otherDay = $this->bare('Karim Uddin', '01712345678', $this->lamp, ['order_date' => now()->subDay()->toDateString()]);
        $otherName = $this->bare('Rahim Mia', '01712345680', $this->lamp);
        $cancelled = $this->bare('Karim Uddin', '01712345678', $this->lamp, ['status' => Order::STATUS_CANCELLED]);
        $history = $this->bare('Karim Uddin', '01712345678', $this->lamp, ['source' => Order::SOURCE_NUPORT_IMPORT]);
        $service = app(DuplicateOrderService::class);

        $others = $service->othersOf(Order::query()->get());
        $this->assertEqualsCanonicalizing([$first->getKey(), $second->getKey()], array_keys($others));
        $this->assertSame([$second->getKey()], $others[$first->getKey()]->modelKeys());
        $this->assertEqualsCanonicalizing([$first->getKey(), $second->getKey()], $service->ids($this->company->getKey()));

        // A finished order is not marked, but a new one next to it still is.
        $first->update(['status' => Order::STATUS_COMPLETED]);
        $this->assertSame([$second->getKey()], $service->ids($this->company->getKey()));

        // Both finished: nothing left to stop.
        $second->update(['status' => Order::STATUS_COMPLETED]);
        $this->assertSame([], $service->ids($this->company->getKey()));
    }

    public function test_the_list_marks_duplicates_and_a_click_takes_the_mark_off_until_the_next_one(): void
    {
        $first = $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $second = $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $plain = $this->bare('Rahim Mia', '01712345680', $this->lamp);
        $this->asAdmin();

        Livewire::test(ListOrders::class)
            ->assertSeeHtml(DuplicateOrderService::mark(collect([$second]), 'zz-ol-dup-chip'))
            ->assertSeeHtml(DuplicateOrderService::mark(collect([$first]), 'zz-ol-dup-chip'))
            ->assertSee('zz-ol-dup')
            ->assertSee('Possible duplicates')
            ->set('activeTab', ListOrders::TAB_DUPLICATES)
            ->assertCanSeeTableRecords([$first, $second])
            ->assertCanNotSeeTableRecords([$plain])
            ->callTableAction('notDuplicate', $first)
            ->assertHasNoActionErrors()
            ->assertDontSee('Possible duplicate of ')
            ->assertCanNotSeeTableRecords([$first, $second]);
        $this->assertNotNull($first->fresh()->duplicate_checked_at);

        $this->travel(5)->minutes();
        $third = $this->bare('Karim Uddin', '01712345678', $this->lamp);
        Livewire::test(ListOrders::class)->assertSeeHtml(DuplicateOrderService::mark(collect([$first, $second]), 'zz-ol-dup-chip'));
        $this->assertCount(3, app(DuplicateOrderService::class)->ids($this->company->getKey()));

        $third->update(['status' => Order::STATUS_CANCELLED]);
        Livewire::test(ListOrders::class)->assertDontSee('Possible duplicate');
    }

    public function test_the_list_looks_for_duplicates_once_for_the_whole_page(): void
    {
        $count = function (): int {
            $queries = 0;
            DB::listen(function ($query) use (&$queries): void {
                $queries += str_contains($query->sql, 'LOWER(TRIM(customer_name))') ? 1 : 0;
            });
            Livewire::test(ListOrders::class);

            return $queries;
        };
        $this->asAdmin();
        $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $few = $count();

        foreach (range(1, 6) as $i) {
            $this->bare('Buyer '.$i, '0171234560'.$i, $this->lamp);
        }

        $this->assertLessThanOrEqual($few * 2, $count(), 'one more order must not mean one more query (the listener of the first count still counts too)');
    }

    public function test_a_super_admin_looking_at_all_companies_has_the_tab_too_and_companies_are_not_mixed(): void
    {
        [$first, $second] = [$this->bare('Karim Uddin', '01712345678', $this->lamp), $this->bare('Karim Uddin', '01712345678', $this->lamp)];
        $other = Company::query()->create(['name' => 'Other', 'slug' => 'other', 'domain' => 'other.example.test', 'domain_verified' => true, 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        $elsewhere = app(CompanyContext::class)->within($other, function () use ($other): Order {
            $order = Order::query()->create([
                'company_id' => $other->getKey(), 'customer_name' => 'Karim Uddin', 'order_date' => now()->toDateString(),
                'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN,
            ]);
            $order->items()->create(['product_id' => $this->lamp->getKey(), 'quantity' => 1, 'unit_price' => 1000]);

            return $order;
        });

        $this->asAdmin();
        app(CompanyContext::class)->all();

        Livewire::test(ListOrders::class)
            ->assertSee('Possible duplicates')
            ->set('activeTab', ListOrders::TAB_DUPLICATES)
            ->assertCanSeeTableRecords([$first, $second])
            ->assertCanNotSeeTableRecords([$elsewhere]);
    }

    public function test_the_order_page_names_the_other_order_and_takes_the_mark_off(): void
    {
        $first = $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $second = $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $this->asAdmin();

        Livewire::test(ViewOrder::class, ['record' => $second->getKey()])
            ->assertSee('This may be a duplicate order')
            ->assertSee($first->order_number)
            ->callAction('notDuplicate')
            ->assertDontSee('This may be a duplicate order');
        Livewire::test(ViewOrder::class, ['record' => $first->getKey()])->assertDontSee('This may be a duplicate order');
    }

    public function test_staff_who_only_look_see_the_mark_but_cannot_take_it_off(): void
    {
        $first = $this->bare('Karim Uddin', '01712345678', $this->lamp);
        $this->bare('Karim Uddin', '01712345678', $this->lamp);
        // An accountant sees the orders but does not change them.
        $viewer = User::factory()->create(['role' => 'accountant']);
        $viewer->companies()->syncWithoutDetaching([$this->company->getKey()]);
        $this->assertFalse($viewer->canPerformModelAbility('update', $first));

        $this->asAdmin($viewer);
        Livewire::test(ListOrders::class)->assertSee('Possible duplicate of ')->assertTableActionHidden('notDuplicate', $first);
        Livewire::test(ViewOrder::class, ['record' => $first->getKey()])->assertSee('This may be a duplicate order')->assertActionHidden('notDuplicate');
    }

    public function test_a_reseller_sees_only_their_own_duplicates_and_cannot_clear_the_stores(): void
    {
        $mine = $this->bare('Karim Uddin', '01712345678', $this->lamp, ['reseller_customer_id' => $this->leader->getKey()]);
        $foreign = $this->bare('Karim Uddin', '01712345678', $this->lamp, ['reseller_customer_id' => $this->member->getKey()]);
        $this->asPortal($this->leader);

        // The same buyer at another reseller: the store sees it, this reseller does not.
        Livewire::test(Orders::class)->assertDontSee('Possible duplicate')->assertDontSee($foreign->order_number);
        $this->assertCount(2, app(DuplicateOrderService::class)->ids($this->company->getKey()));

        $again = $this->bare('Karim Uddin', '01712345678', $this->lamp, ['reseller_customer_id' => $this->leader->getKey()]);
        Livewire::test(Orders::class)
            ->assertSee('Possible duplicates')
            ->assertSee('Possible duplicate of '.$again->order_number)
            ->assertDontSee($foreign->order_number)
            ->call('setStage', Orders::CHIP_DUPLICATES)
            ->assertCanSeeTableRecords([$mine, $again])
            ->callTableAction('notDuplicate', $mine)
            ->assertDontSee('Possible duplicate of ');

        // Between their own two the mark is gone; against the other reseller's order the store still has it.
        $service = app(DuplicateOrderService::class);
        $this->assertSame([], $service->ids($this->company->getKey(), $this->leader->getKey()));
        $this->assertSame([$foreign->getKey()], $service->othersOfOne($mine->fresh())->modelKeys());
    }

    // ------------------------------------------------------------ helpers

    protected function buyer(): array
    {
        return ['name' => 'Karim Uddin', 'phone' => '01712345678', 'address' => 'Mirpur, Dhaka'];
    }

    protected function checkout(array $data = [], int $quantity = 1): TestResponse
    {
        app(CompanyContext::class)->set($this->company);
        app(StorefrontCart::class)->add($this->company, $this->lamp, $quantity);
        $response = $this->post('http://dup.example.test/checkout', $data + $this->buyer() + ['payment_method' => 'cod']);
        app(StorefrontCart::class)->clear($this->company);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function place(Customer $reseller, string $phone = '01877886233'): Order
    {
        return app(ResellerOrderPlacementService::class)->place(
            $reseller,
            ['name' => 'Buyer', 'phone' => $phone, 'address' => 'Dhaka, Mirpur 10, Road 5', 'note' => null],
            [['product_id' => $this->lamp->getKey(), 'quantity' => 1, 'price' => 1000]],
        );
    }

    /** An order as staff or a sync would leave it, straight in the database. */
    protected function bare(string $name, string $phone, Product $product, array $extra = []): Order
    {
        $customer = Customer::query()->firstOrCreate(['company_id' => $this->company->getKey(), 'phone' => $phone], ['name' => $name, 'address' => 'Mirpur, Dhaka', 'is_active' => true]);
        $order = Order::query()->create($extra + [
            'company_id' => $this->company->getKey(), 'customer_id' => $customer->getKey(), 'customer_name' => $name,
            'order_date' => now()->toDateString(), 'status' => Order::STATUS_CONFIRMED, 'source' => Order::SOURCE_ADMIN,
        ]);
        $order->items()->create(['product_id' => $product->getKey(), 'quantity' => 1, 'unit_price' => 1000]);

        return $order->fresh();
    }

    protected function asAdmin(?User $user = null): void
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user ?? User::factory()->create(['role' => 'super_admin']));
    }
}
