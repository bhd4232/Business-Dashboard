<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Vouchers;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ResellerBalanceVoucher;
use App\Models\ResellerCommission;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request (2026-11-13): staff pay a reseller's zero-condition order from
 * the reseller's own balance (deposit first, then earnings) and a voucher with
 * the products and delivery charge reaches the reseller's portal, where it can
 * be downloaded.
 */
class ResellerBalanceVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected StorefrontPaymentMethod $bkash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Parcel Co', 'slug' => 'parcel-co', 'domain' => 'parcel-co.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'PCL', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false, 'reseller_cost_per_unit' => 10,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->bkash = StorefrontPaymentMethod::query()->create([
            'company_id' => $this->company->getKey(), 'type' => StorefrontPaymentMethod::TYPE_MANUAL,
            'name' => 'bKash', 'account_number' => '01800000000', 'instructions' => 'Send money', 'is_active' => true,
        ]);
        $this->reseller = $this->makeReseller('01711000001');
        Queue::fake();
    }

    public function test_the_deposit_pays_the_order_and_a_voucher_is_made(): void
    {
        $order = $this->unpaidOrder();
        $this->creditDeposit(5000);
        $service = app(ResellerOwnCourierService::class);

        $voucher = $service->payFromBalance($order, $this->staff()->getKey());

        $total = (float) $order->total_amount;
        $this->assertSame($total, (float) $voucher->from_deposit);
        $this->assertSame(0.0, (float) $voucher->from_earnings);
        $this->assertEqualsWithDelta((float) $order->shipping_fee, (float) $voucher->delivery_charge, 0.001);
        $this->assertEqualsWithDelta($total - (float) $order->shipping_fee, (float) $voucher->product_amount, 0.001);
        $this->assertStringStartsWith('RV-', $voucher->voucher_number);
        $this->assertSame(5000 - $total, $service->depositBalance($this->reseller));
        $this->assertSame('verified', $service->paymentState($order->fresh()->load('resellerAdvancePayments')));
        // The payment the reseller had sent and was still waiting is closed.
        $this->assertSame(StorefrontPayment::STATUS_FAILED, StorefrontPayment::query()->where('gateway', StorefrontPaymentMethod::TYPE_MANUAL)->first()->status);
        $this->assertSame(0.0, (float) $order->fresh()->due_amount);
        $this->assertFalse($service->canPayFromBalance($order->fresh()));
    }

    public function test_the_earnings_cover_what_the_deposit_cannot(): void
    {
        $order = $this->unpaidOrder();
        $total = (float) $order->total_amount;
        $this->earn(800);
        $this->creditDeposit(100);
        $service = app(ResellerOwnCourierService::class);

        $voucher = $service->payFromBalance($order);

        $this->assertSame(100.0, (float) $voucher->from_deposit);
        $this->assertSame(round($total - 100, 2), (float) $voucher->from_earnings);
        $this->assertSame(0.0, $service->depositBalance($this->reseller));
        $balances = app(ResellerCommissionService::class)->balances($this->reseller);
        $this->assertSame(round($total - 100, 2), $balances['spent']);
        $this->assertSame(round(800 - ($total - 100), 2), $balances['available']);
        $this->assertSame(1, OrderPayment::query()->where('order_id', $order->getKey())->where('note', 'like', '%earnings%')->count());
    }

    public function test_nothing_is_taken_when_the_two_balances_together_are_not_enough(): void
    {
        $order = $this->unpaidOrder();
        $this->earn(50);
        $this->creditDeposit(100);
        $service = app(ResellerOwnCourierService::class);

        $this->expectException(ValidationException::class);

        try {
            $service->payFromBalance($order);
        } finally {
            $this->assertSame(0, ResellerBalanceVoucher::query()->count());
            $this->assertSame(100.0, $service->depositBalance($this->reseller));
            $this->assertSame(50.0, app(ResellerCommissionService::class)->balances($this->reseller)['available']);
            $this->assertSame(StorefrontPayment::STATUS_PENDING, StorefrontPayment::query()->first()->status);
        }
    }

    public function test_it_cannot_be_paid_twice(): void
    {
        $order = $this->unpaidOrder();
        $this->creditDeposit(5000);
        $service = app(ResellerOwnCourierService::class);
        $service->payFromBalance($order);

        $this->assertSame([], array_diff([true], [! $service->canPayFromBalance($order->fresh())]));
        $this->expectException(ValidationException::class);
        $service->payFromBalance($order->fresh());
    }

    public function test_a_cancelled_order_gives_back_the_deposit_and_the_earnings(): void
    {
        $order = $this->unpaidOrder();
        $total = (float) $order->total_amount;
        $this->earn(800);
        $this->creditDeposit(100);
        $service = app(ResellerOwnCourierService::class);
        $service->payFromBalance($order);

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);

        $this->assertSame(100.0, $service->depositBalance($this->reseller));
        $this->assertSame(800.0, app(ResellerCommissionService::class)->balances($this->reseller)['available']);
        $this->assertSame(round($total - 100, 2), (float) ResellerBalanceVoucher::query()->first()->earnings_returned);
    }

    public function test_the_reseller_pays_a_new_zero_condition_order_from_their_own_balance(): void
    {
        $this->unpaidOrder();
        $this->earn(1000);
        $this->creditDeposit(100);
        $ring = Product::query()->first();

        $order = $this->placeZero(
            [['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]],
            ['payment_method_id' => ResellerOwnCourierService::BALANCE, 'sender' => '', 'transaction_id' => ''],
        );

        $voucher = ResellerBalanceVoucher::query()->where('order_id', $order->getKey())->firstOrFail();
        $this->assertSame('verified', app(ResellerOwnCourierService::class)->paymentState($order->load('resellerAdvancePayments')));
        $this->assertSame(0.0, app(ResellerOwnCourierService::class)->depositBalance($this->reseller));
        $this->assertEqualsWithDelta((float) $order->total_amount, $voucher->totalAmount() + 0.0, 0.01);
        $this->assertNull($voucher->created_by);
        $this->assertSame(0, $order->resellerAdvancePayments()->where('status', StorefrontPayment::STATUS_PENDING)->count());
    }

    public function test_the_balance_option_is_refused_when_the_balance_is_not_enough(): void
    {
        $this->unpaidOrder();
        $ring = Product::query()->first();

        $this->expectException(ValidationException::class);
        $before = Order::query()->count();

        try {
            $this->placeZero(
                [['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]],
                ['payment_method_id' => ResellerOwnCourierService::BALANCE, 'sender' => '', 'transaction_id' => ''],
            );
        } finally {
            $this->assertSame($before, Order::query()->count());
        }
    }

    public function test_the_store_cost_of_a_cod_order_is_taken_and_given_back_on_delivery(): void
    {
        $order = $this->codOrder();
        $service = app(ResellerOwnCourierService::class);
        $this->earn(500);
        $this->creditDeposit(100);
        $cost = $service->storeCost($order);

        $this->assertSame(310.0, $cost['products']);
        $this->assertGreaterThan(0, $cost['delivery']);
        $this->assertTrue($service->canTakeCostFromBalance($order));

        $voucher = $service->takeCostFromBalance($order);

        $this->assertTrue($voucher->is_cod);
        $this->assertEqualsWithDelta($cost['total'], $voucher->totalAmount(), 0.001);
        $this->assertSame(100.0, (float) $voucher->from_deposit);
        $this->assertSame(0.0, $service->depositBalance($this->reseller));
        // Still cash on delivery: nothing recorded as paid on the order, and it cannot be taken twice.
        $this->assertSame(0, OrderPayment::query()->where('order_id', $order->getKey())->count());
        $this->assertFalse($service->canTakeCostFromBalance($order->fresh()));
        $this->assertEqualsWithDelta(500 - ($cost['total'] - 100), app(ResellerCommissionService::class)->balances($this->reseller)['available'], 0.01);

        $order->fresh()->update(['delivery_status' => \App\Models\CourierBooking::STATUS_DELIVERED]);

        $this->assertSame(100.0, $service->depositBalance($this->reseller));
        // The cost is back and the margin (500 - 310) is now payable on top of the 500 earned before.
        $this->assertSame(690.0, app(ResellerCommissionService::class)->balances($this->reseller)['available']);
        $this->assertFalse($voucher->fresh()->isOpenCost());
        // Delivering again gives nothing back twice.
        $order->fresh()->touch();
        $this->assertSame(100.0, $service->depositBalance($this->reseller));
    }

    public function test_a_cod_cost_is_given_back_when_the_order_is_cancelled_and_refused_when_short(): void
    {
        $order = $this->codOrder();
        $service = app(ResellerOwnCourierService::class);

        try {
            $service->takeCostFromBalance($order);
            $this->fail('Expected a validation error.');
        } catch (ValidationException) {
            $this->assertSame(0, ResellerBalanceVoucher::query()->count());
        }

        $this->creditDeposit(5000);
        $service->takeCostFromBalance($order);
        $this->assertLessThan(5000, $service->depositBalance($this->reseller));

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);

        $this->assertSame(5000.0, $service->depositBalance($this->reseller));
    }

    public function test_the_cost_option_is_not_for_zero_condition_or_booked_orders(): void
    {
        $service = app(ResellerOwnCourierService::class);
        $this->assertFalse($service->canTakeCostFromBalance($this->unpaidOrder()));

        $cod = $this->codOrder();
        $cod->forceFill(['delivery_status' => \App\Models\CourierBooking::STATUS_BOOKED])->save();
        $this->assertFalse($service->canTakeCostFromBalance($cod->fresh()));
    }

    public function test_staff_pay_from_the_order_page(): void
    {
        $order = $this->unpaidOrder();
        $this->creditDeposit(5000);
        $this->actAsStaff();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->assertActionVisible('payFromResellerBalance')
            ->callAction('payFromResellerBalance')
            ->assertNotified()
            ->assertActionHidden('payFromResellerBalance');

        $this->assertSame(1, ResellerBalanceVoucher::query()->count());
    }

    public function test_the_balance_statement_lists_every_movement_and_ends_on_the_real_balance(): void
    {
        // Owner request 2026-11-15: deposit and earnings movements on one statement.
        $order = $this->unpaidOrder();
        $this->earn(300);
        $this->creditDeposit(200);
        $service = app(ResellerOwnCourierService::class);
        $voucher = $service->payFromBalance($order);

        $statement = app(\App\Services\ResellerBalanceStatementService::class)->build($this->reseller->fresh());
        $real = round($service->depositBalance($this->reseller) + app(ResellerCommissionService::class)->balances($this->reseller)['available'], 2);

        $this->assertSame($real, $statement['balance']);
        $this->assertSame($real, $statement['rows']->first()['balance']);
        $this->assertSame($service->depositBalance($this->reseller), $statement['deposit']);
        $this->assertSame(round((float) array_sum($statement['rows']->pluck('amount')->all()), 2), $statement['balance']);
        if ((float) $voucher->from_earnings > 0) {
            $this->assertTrue($statement['rows']->contains(fn (array $row): bool => $row['amount'] === -(float) $voucher->from_earnings && $row['part'] === 'earnings'));
        }

        // Another reseller's movements never show.
        $other = $this->makeReseller('01711000003');
        ResellerDepositEntry::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $other->getKey(),
            'type' => ResellerDepositEntry::TYPE_OVERPAYMENT, 'amount' => 9999,
        ]);
        $this->assertSame($real, app(\App\Services\ResellerBalanceStatementService::class)->build($this->reseller->fresh())['balance']);

        $this->asPortal();
        Livewire::test(\App\Filament\Reseller\Pages\Statement::class)
            ->assertSeeHtml('data-balance-statement')
            ->assertSee('Balance statement')
            ->assertDontSee('9,999')
            ->callAction('csv')
            ->assertFileDownloaded('balance-statement-'.\App\Support\LocalTime::today().'.csv')
            ->callAction('pdf')
            ->assertFileDownloaded('balance-statement-'.\App\Support\LocalTime::today().'.pdf');

        // Narrowed by part and date: fewer lines, each keeping its real balance.
        $books = app(\App\Services\ResellerBalanceStatementService::class);
        $deposits = $books->filtered($statement, part: 'deposit');
        $this->assertNotEmpty($deposits);
        $this->assertSame(['deposit'], $deposits->pluck('part')->unique()->values()->all());
        $this->assertTrue($books->filtered($statement, from: now()->addDay()->toDateString())->isEmpty());
        $this->assertSame($statement['rows']->count(), $books->filtered($statement, from: now()->subDay()->toDateString(), until: now()->addDay()->toDateString())->count());

        Livewire::test(\App\Filament\Reseller\Pages\Earnings::class)
            ->callAction('csv')
            ->assertFileDownloaded('earnings-'.\App\Support\LocalTime::today().'.csv');

        $this->actAsStaff();
        Livewire::test(\App\Filament\Resources\Resellers\Pages\ViewReseller::class, ['record' => $this->reseller->getKey()])
            ->assertActionVisible('balanceStatement')
            ->mountAction('balanceStatement')
            ->assertMountedActionModalSeeHtml('data-balance-statement');
    }

    public function test_the_reseller_can_change_an_order_whose_cost_is_held_and_the_held_amount_follows(): void
    {
        $order = $this->codOrder();
        $line = $order->items()->sole();
        $service = app(ResellerOwnCourierService::class);
        $commissions = app(ResellerCommissionService::class);
        $placement = app(ResellerOrderPlacementService::class);
        $buyer = ['name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur'];
        $this->earn(1500);
        $this->creditDeposit(100);
        $before = $service->storeCost($order)['total'];
        $voucher = $service->takeCostFromBalance($order);
        $total = fn (): float => round($service->depositBalance($this->reseller) + $commissions->balances($this->reseller)['available'], 2);

        $this->assertTrue($service->canEdit($order->fresh()));
        $this->assertEqualsWithDelta(1600 - $before, $total(), 0.01);

        // Two pieces instead of one: the extra cost comes from the earnings (the deposit is used up).
        $placement->updateOrder($this->reseller, $order, $buyer, [['item_id' => $line->getKey(), 'quantity' => 2, 'price' => 500]]);
        $more = $service->storeCost($order->fresh())['total'];

        $this->assertGreaterThan($before, $more);
        $this->assertSame(1, ResellerBalanceVoucher::query()->where('order_id', $order->getKey())->count());
        $this->assertEqualsWithDelta($more, $voucher->fresh()->totalAmount(), 0.01);
        $this->assertSame(100.0, (float) $voucher->fresh()->from_deposit);
        $this->assertEqualsWithDelta(1600 - $more, $total(), 0.01);

        // Back to one piece: the difference is given back, to the earnings first.
        $placement->updateOrder($this->reseller, $order, $buyer, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 500]]);

        $this->assertEqualsWithDelta($before, $voucher->fresh()->totalAmount(), 0.01);
        $this->assertSame(100.0, (float) $voucher->fresh()->from_deposit);
        $this->assertEqualsWithDelta(1600 - $before, $total(), 0.01);

        // More than the balance covers: the change is refused and nothing moves.
        $errors = $this->errorsFor(fn () => $placement->updateOrder($this->reseller, $order, $buyer, [['item_id' => $line->getKey(), 'quantity' => 10, 'price' => 500]]));
        $this->assertArrayHasKey('data.items', $errors);
        $this->assertSame(1, (int) $line->fresh()->quantity);
        $this->assertEqualsWithDelta($before, $voucher->fresh()->totalAmount(), 0.01);

        // The delivery method cannot change while the cost is held.
        $errors = $this->errorsFor(fn () => $placement->updateOrder($this->reseller, $order, $buyer, [['item_id' => $line->getKey(), 'quantity' => 1, 'price' => 500]], [], [], 'zero'));
        $this->assertArrayHasKey('data.delivery_method', $errors);

        // The statement still ends on the real balance, and delivery gives the whole (changed) cost back.
        $this->assertEqualsWithDelta($total(), app(\App\Services\ResellerBalanceStatementService::class)->build($this->reseller)['balance'], 0.01);
        $placement->updateOrder($this->reseller, $order, $buyer, [['item_id' => $line->getKey(), 'quantity' => 2, 'price' => 500]]);
        $order->fresh()->update(['delivery_status' => \App\Models\CourierBooking::STATUS_DELIVERED]);
        $this->assertSame(100.0, $service->depositBalance($this->reseller));
        $this->assertFalse($voucher->fresh()->isOpenCost());

        // The edit page tells the reseller the cost is held.
        $held = $this->codOrder();
        $this->creditDeposit(2000);
        $service->takeCostFromBalance($held);
        $this->asPortal();
        Livewire::test(\App\Filament\Reseller\Pages\EditOrder::class, ['record' => $held->getKey()])
            ->assertSeeHtml('data-held-cost-note');
    }

    public function test_a_discount_on_a_reseller_order_comes_off_the_resellers_profit_and_the_courier_collects_less(): void
    {
        // Owner rule (2026-11-16): the customer is the reseller's, so a discount is the reseller's, never the store's.
        $order = $this->codOrder();
        $commission = fn (): ResellerCommission => ResellerCommission::query()->where('order_id', $order->getKey())->sole();

        $this->assertSame(190.0, (float) $commission()->amount);
        $this->assertSame(570.0, $order->fresh()->courierCodAmount());

        $this->actAsStaff();
        Livewire::test(\App\Filament\Resources\Orders\Pages\EditOrder::class, ['record' => $order->getRouteKey()])
            ->set('data.discount', 50)
            ->call('save')
            ->assertHasNoFormErrors();

        $order = $order->fresh();
        // The customer pays 50 less, the courier is asked for 50 less, and the booking form starts on that amount.
        $this->assertSame(520.0, (float) $order->total_amount);
        $this->assertSame(520.0, $order->courierCodAmount());
        $this->assertSame(520.0, (float) app(\App\Services\CourierService::class)->bookingFormDefaults($order)['cod_amount']);
        // The 50 is the reseller's: profit 190 -> 140; the store still gets its 310 and the delivery charge.
        $this->assertSame(140.0, (float) $commission()->amount);
        $this->assertSame(450.0, (float) $commission()->sales_amount);
        $this->assertSame(310.0, (float) $commission()->base_amount);

        // Booked with a courier company (Steadfast, no amount typed): the amount it is sent is the discounted one.
        $base = \App\Services\SteadfastCourierClient::DEFAULT_BASE_URL;
        \Illuminate\Support\Facades\Http::fake([$base.'/create_order' => \Illuminate\Support\Facades\Http::response([
            'status' => 200, 'consignment' => ['consignment_id' => 77, 'tracking_code' => 'TRK77', 'cod_amount' => 520, 'status' => 'in_review'],
        ])]);
        $provider = \App\Models\CourierProvider::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Steadfast', 'slug' => 'steadfast', 'driver' => \App\Models\CourierProvider::DRIVER_STEADFAST,
            'credentials' => ['api_key' => 'k', 'secret_key' => 's'], 'settings' => ['base_url' => $base], 'is_active' => true,
        ]);
        $booking = app(\App\Services\CourierService::class)->createSteadfastBooking($order, $provider, []);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/create_order') && (float) $request['cod_amount'] === 520.0);
        $this->assertSame(520.0, (float) $booking->cod_amount);

        // A discount given after the booking: the courier still has 520, and the app says so (it cannot change it there).
        $order->update(['discount' => 80]);
        $mismatch = app(\App\Services\CourierService::class)->codMismatch($order->fresh());
        $this->assertSame(520.0, $mismatch['booked']);
        $this->assertSame(490.0, $mismatch['needed']);
        $this->assertSame(110.0, (float) $commission()->amount);

        // A discount larger than the profit leaves no profit (never a negative one).
        $order->update(['discount' => 300]);
        $this->assertSame(0.0, (float) $commission()->amount);
    }

    public function test_staff_changing_the_items_of_an_order_with_a_held_cost_moves_the_held_amount_and_is_refused_when_the_balance_is_short(): void
    {
        // Owner request (2026-11-18): the ERP edit now keeps the held store cost in step with the items.
        $order = $this->codOrder();
        $line = $order->items()->sole();
        $service = app(ResellerOwnCourierService::class);
        $this->earn(1500);
        $this->creditDeposit(100);
        $before = $service->storeCost($order)['total'];
        $voucher = $service->takeCostFromBalance($order);
        $total = fn (): float => round($service->depositBalance($this->reseller) + app(ResellerCommissionService::class)->balances($this->reseller)['available'], 2);
        $this->actAsStaff();
        $edit = fn () => Livewire::test(\App\Filament\Resources\Orders\Pages\EditOrder::class, ['record' => $order->getRouteKey()]);
        $withQuantity = function ($component, int $quantity) {
            return $component->set('data.items', collect($component->get('data.items'))->map(fn (array $item): array => [...$item, 'quantity' => $quantity])->all());
        };

        // Two pieces: the held amount follows (the deposit part stays, the earnings carry the rest).
        $withQuantity($edit(), 2)->call('save')->assertHasNoFormErrors();
        $more = $service->storeCost($order->fresh())['total'];
        $this->assertGreaterThan($before, $more);
        $this->assertEqualsWithDelta($more, $voucher->fresh()->totalAmount(), 0.01);
        $this->assertSame(1, ResellerBalanceVoucher::query()->where('order_id', $order->getKey())->count());
        $this->assertEqualsWithDelta(1600 - $more, $total(), 0.01);

        // Back to one: the difference is given back.
        $withQuantity($edit(), 1)->call('save')->assertHasNoFormErrors();
        $this->assertEqualsWithDelta($before, $voucher->fresh()->totalAmount(), 0.01);
        $this->assertEqualsWithDelta(1600 - $before, $total(), 0.01);

        // Far more than the balance can carry: refused before anything is saved, staff are told.
        $withQuantity($edit(), 9)->call('save')->assertNotified(__('The reseller\'s balance does not cover this change'));
        $this->assertSame(1, (int) $line->fresh()->quantity);
        $this->assertEqualsWithDelta($before, $voucher->fresh()->totalAmount(), 0.01);
        $this->assertEqualsWithDelta(1600 - $before, $total(), 0.01);
    }

    public function test_the_reseller_is_told_when_a_cancelled_order_gives_back_what_was_taken_from_their_balance(): void
    {
        $order = $this->unpaidOrder();
        $this->earn(800);
        $this->creditDeposit(100);
        $service = app(ResellerOwnCourierService::class);
        $voucher = $service->payFromBalance($order);
        $jobs = fn (): \Illuminate\Support\Collection => Queue::pushed(\App\Jobs\SendResellerNotificationJob::class, fn ($job): bool => $job->event === 'balance_returned');
        $this->assertCount(0, $jobs());

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);

        // Both parts that were taken are shown as given back on the voucher, and one SMS is queued for the voucher.
        $voucher = $voucher->fresh();
        $this->assertSame((float) $voucher->from_deposit, (float) $voucher->deposit_returned);
        $this->assertSame((float) $voucher->from_earnings, (float) $voucher->earnings_returned);
        $this->assertCount(1, $jobs());
        $job = $jobs()->first();
        $this->assertSame((int) $voucher->getKey(), $job->subjectId);

        // The text names what came back (deposit + earnings) and the balance it left, in the company's gateway.
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Http::fake(['sms.example.test/*' => \Illuminate\Support\Facades\Http::response('{"response_code":202}', 200)]);
        $this->company->storefrontSetting->forceFill([
            'notification_credentials' => ['sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}', 'sms_api_key' => 'key', 'sms_sender_id' => '8809617643387'],
        ])->save();
        $this->assertTrue(app(\App\Services\ResellerNotificationService::class)->send($job->companyId, $job->event, $job->resellerId, $job->subjectId, $job->once));
        $money = fn (float $amount): string => \App\Support\MoneyFormatter::currency($amount, 'BDT');
        $text = urldecode((string) collect(\Illuminate\Support\Facades\Http::recorded())->first()[0]->url());
        $this->assertStringContainsString($money((float) $voucher->totalAmount()).' taken for order '.$order->order_number.' was given back', $text);
        $this->assertStringContainsString('Your balance is now '.$money(900), $text);

        // The same cancelled order saved again does not tell the reseller twice.
        $this->assertFalse(app(\App\Services\ResellerNotificationService::class)->send($job->companyId, $job->event, $job->resellerId, $job->subjectId, $job->once));
    }

    public function test_an_order_paid_from_the_balance_names_its_payments_reseller_balance_not_other(): void
    {
        $order = $this->unpaidOrder();
        $this->earn(800);
        $this->creditDeposit(100);
        app(ResellerOwnCourierService::class)->payFromBalance($order);

        $payments = \App\Models\OrderPayment::query()->where('order_id', $order->getKey())->get();
        $this->assertCount(2, $payments);
        $this->assertSame(['reseller_balance'], $payments->pluck('method')->unique()->values()->all());
        foreach ($payments as $payment) {
            $html = view('filament.orders.relation-cards.payment', ['record' => $payment])->render();
            $this->assertStringContainsString('Reseller balance', $html);
            $this->assertStringNotContainsString('Other', $html);
        }
        // It is not offered when staff record a payment by hand.
        $this->assertArrayNotHasKey('reseller_balance', \App\Models\OrderPayment::METHODS);

        // Payments recorded before the change are relabelled; an unrelated "other" payment is left alone.
        $now = now();
        $old = \Illuminate\Support\Facades\DB::table('order_payments')->insertGetId(['company_id' => $this->company->getKey(), 'order_id' => $order->getKey(), 'type' => 'advance', 'method' => 'other', 'amount' => 10, 'note' => 'Paid from the reseller\'s earnings.', 'paid_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
        $keep = \Illuminate\Support\Facades\DB::table('order_payments')->insertGetId(['company_id' => $this->company->getKey(), 'order_id' => $order->getKey(), 'type' => 'advance', 'method' => 'other', 'amount' => 10, 'note' => 'Cheque', 'paid_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
        (require base_path('database/migrations/2026_11_18_120000_label_reseller_balance_order_payments.php'))->up();
        $this->assertSame('reseller_balance', \Illuminate\Support\Facades\DB::table('order_payments')->where('id', $old)->value('method'));
        $this->assertSame('other', \Illuminate\Support\Facades\DB::table('order_payments')->where('id', $keep)->value('method'));
    }

    public function test_staff_cannot_give_a_discount_larger_than_the_resellers_profit(): void
    {
        // Owner rule (2026-11-18): the discount is the reseller's, so at most their profit (here 500 - 310 = 190).
        $order = $this->codOrder();
        $service = app(\App\Services\ResellerOrderAssignmentService::class);
        $this->actAsStaff();
        $edit = fn () => Livewire::test(\App\Filament\Resources\Orders\Pages\EditOrder::class, ['record' => $order->getRouteKey()]);

        $row = ['product_id' => $order->items()->sole()->product_id, 'quantity' => 1, 'unit_price' => 500];
        $this->assertSame(190.0, $service->maxDiscount($order->fresh(), $order->reseller_customer_id, ['record-'.$order->items()->sole()->getKey() => $row]));

        // More than the profit: refused, the order is untouched.
        $edit()->set('data.discount', 191)->call('save')->assertHasFormErrors(['discount']);
        $this->assertSame(0.0, (float) $order->fresh()->discount);

        // Exactly the profit: accepted, and the reseller is left with no profit on it (never a negative one).
        $edit()->set('data.discount', 190)->call('save')->assertHasNoFormErrors();
        $this->assertSame(190.0, (float) $order->fresh()->discount);
        $this->assertSame(0.0, (float) ResellerCommission::query()->where('order_id', $order->getKey())->sole()->amount);

        // Lowering the price of the line lowers the ceiling at once: a discount of 190 no longer fits a price of 400.
        $edit()->set('data.items', collect($edit()->get('data.items'))->map(fn (array $item): array => [...$item, 'unit_price' => 400])->all())
            ->call('save')->assertHasFormErrors(['discount']);
    }

    public function test_the_discount_ceiling_only_applies_to_store_delivered_reseller_orders(): void
    {
        $service = app(\App\Services\ResellerOrderAssignmentService::class);
        $row = fn (int $productId): array => ['product_id' => $productId, 'quantity' => 2, 'unit_price' => 500];
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);

        // An order of no reseller: no ceiling.
        $this->assertNull($service->maxDiscount(null, null, ['a' => $row($ring->getKey())]));
        // A new ERP order assigned to the reseller: the ceiling is 2 x (500 - 310), the line costed at today's store rate.
        $this->assertSame(380.0, $service->maxDiscount(null, $this->reseller->getKey(), ['a' => $row($ring->getKey())]));
        // A product with no wholesale rate has no profit line, so nothing may be taken off for it.
        $plain = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Plain', 'sku' => 'PL-'.Str::random(6), 'price' => 80, 'sale_price' => 80,
            'cost_price' => 20, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
        $this->assertSame(0.0, $service->maxDiscount(null, $this->reseller->getKey(), ['a' => ['product_id' => $plain->getKey(), 'quantity' => 1, 'unit_price' => 80]]));
        // A zero-condition order (paid in advance): the reseller pays the store's price and has no profit line, no ceiling.
        $zero = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]);
        $this->assertNull($service->maxDiscount($zero, $zero->reseller_customer_id, ['a' => $row($ring->getKey())]));
    }

    public function test_the_reseller_gets_an_sms_when_a_cost_is_taken_and_when_it_is_given_back(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Http::fake(['sms.example.test/*' => \Illuminate\Support\Facades\Http::response('{"response_code":202}', 200)]);
        $this->company->storefrontSetting->forceFill([
            // A numeric sender ID sends the English built-in text.
            'notification_credentials' => ['sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}', 'sms_api_key' => 'key', 'sms_sender_id' => '8809617643387'],
            'reseller_message_balance_returned' => 'Back :amount for :order, voucher :voucher, now :balance',
        ])->save();
        $notifications = app(\App\Services\ResellerNotificationService::class);
        $service = app(ResellerOwnCourierService::class);
        $sent = fn (): array => collect(\Illuminate\Support\Facades\Http::recorded())->map(fn (array $pair): string => urldecode($pair[0]->url()))->all();
        $jobs = fn (string $event): \Illuminate\Support\Collection => Queue::pushed(\App\Jobs\SendResellerNotificationJob::class, fn ($job): bool => $job->event === $event);

        $order = $this->codOrder();
        $this->earn(500);
        $this->creditDeposit(100);
        $cost = $service->storeCost($order)['total'];
        $voucher = $service->takeCostFromBalance($order);

        // One queued SMS for the cost taken, none yet for a return.
        $this->assertCount(1, $jobs('balance_taken'));
        $this->assertCount(0, $jobs('balance_returned'));
        $job = $jobs('balance_taken')->first();
        $this->assertSame((int) $voucher->getKey(), $job->subjectId);
        $this->assertTrue($notifications->send($job->companyId, $job->event, $job->resellerId, $job->subjectId, $job->once));
        $money = fn (float $amount): string => \App\Support\MoneyFormatter::currency($amount, 'BDT');
        $this->assertStringContainsString($money($cost).' was taken from your balance for order '.$order->order_number.' (voucher '.$voucher->voucher_number.')', $sent()[0]);
        $this->assertStringContainsString('Your balance is now '.$money(600 - $cost).'.', $sent()[0]);
        // The same voucher is never messaged twice.
        $this->assertFalse($notifications->send($job->companyId, $job->event, $job->resellerId, $job->subjectId, $job->once));

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);
        $order->fresh()->touch();

        $this->assertCount(1, $jobs('balance_returned'));
        $job = $jobs('balance_returned')->first();
        $this->assertTrue($notifications->send($job->companyId, $job->event, $job->resellerId, $job->subjectId, $job->once));
        // The company's own wording, and the balance is the deposit and the earnings together again.
        $this->assertStringContainsString('Back '.$money($cost).' for '.$order->order_number.', voucher '.$voucher->voucher_number.', now '.$money(600), $sent()[1]);
        $this->assertCount(2, $sent());

        // Paying a zero-condition order from the balance is messaged too.
        $paid = $service->payFromBalance($this->unpaidOrder());
        $this->assertTrue($jobs('balance_taken')->contains(fn ($job): bool => $job->subjectId === (int) $paid->getKey()));
    }

    public function test_the_reseller_sees_only_their_vouchers_and_downloads_a_pdf(): void
    {
        $order = $this->unpaidOrder();
        $this->creditDeposit(5000);
        $voucher = app(ResellerOwnCourierService::class)->payFromBalance($order);

        $other = $this->makeReseller('01711000002');
        $foreign = ResellerBalanceVoucher::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $other->getKey(), 'order_id' => $order->getKey(),
            'voucher_number' => 'RV-999999', 'product_amount' => 10, 'delivery_charge' => 5, 'from_deposit' => 15, 'from_earnings' => 0,
        ]);

        $this->asPortal();
        Livewire::test(Vouchers::class)
            ->assertCanSeeTableRecords([$voucher])
            ->assertCanNotSeeTableRecords([$foreign])
            // Phone: one card per voucher, so the Download button is not pushed off the screen.
            ->assertSeeHtml('data-voucher-card');

        $this->company->forceFill(['reseller_portal_domain' => 'reseller.parcel-co.example.test'])->save();
        $host = 'http://reseller.parcel-co.example.test';

        $response = $this->get($host.route('reseller.portal.vouchers.pdf', $voucher, false));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        // Drawn by mPDF in Anek Bangla (dompdf printed Bangla names and the taka sign as boxes).
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringContainsString('AnekBangla', (string) $response->getContent());

        // The order's activity names what happened instead of a raw event key.
        $feed = app(\App\Services\OrderActivityFeedService::class)->narrate($order->fresh());
        $text = json_encode($feed);
        $this->assertStringContainsString('paid from the reseller', $text);
        $this->assertStringNotContainsString('Reseller_order_paid_from_balance', $text);
        // Another reseller's voucher is not theirs to download.
        $this->get($host.route('reseller.portal.vouchers.pdf', $foreign, false))->assertNotFound();
    }

    protected function placeZero(array $lines, ?array $payment = null): Order
    {
        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], $lines, null, $payment ?? [
            'payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => 'TRX1',
        ], separate: true);
    }

    protected function errorsFor(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        $this->fail('Expected a validation error.');
    }

    protected function expectsValidation(callable $callback): void
    {
        $this->assertNotSame([], $this->errorsFor($callback));
    }

    protected function asPortal(): void
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');
    }

    protected function staff(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    protected function actAsStaff(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff())->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_staff_pay_a_cash_on_delivery_order_which_becomes_zero_condition(): void
    {
        // Owner request 2026-12-23: any reseller order can be paid from the balance.
        $order = $this->codOrder();
        $item = $order->items()->first();
        $rate = (float) $item->reseller_base_price;
        $fee = (float) $order->shipping_fee;
        $this->earn(800);
        $this->actAsStaff();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->assertActionVisible('payFromResellerBalance')
            ->callAction('payFromResellerBalance')
            ->assertNotified()
            ->assertActionHidden('payFromResellerBalance');

        $order = $order->fresh();
        $item = $item->fresh();
        $this->assertTrue($order->reseller_zero_condition);
        $this->assertSame($rate, (float) $item->unit_price);
        $this->assertSame(500.0, $item->buyerUnitPrice());
        $this->assertSame($rate + $fee, (float) $order->total_amount);
        $this->assertSame(0.0, (float) $order->due_amount);
        $this->assertSame(0.0, $order->courierCodAmount());
        $this->assertSame(0.0, (float) ResellerCommission::query()->where('order_id', $order->getKey())->value('amount'));
        $this->assertSame($rate + $fee, (float) ResellerBalanceVoucher::query()->first()->from_earnings);
        $this->assertSame(800 - $rate - $fee, app(ResellerCommissionService::class)->balances($this->reseller)['available']);
    }

    public function test_the_orders_list_offers_it_only_on_reseller_orders(): void
    {
        $order = $this->codOrder();
        $plain = Order::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $order->customer_id, 'customer_name' => 'Buyer',
            'order_date' => now()->toDateString(), 'status' => 'draft',
        ]);
        $this->earn(800);
        $this->actAsStaff();

        Livewire::test(ListOrders::class)
            ->assertTableActionVisible('payFromResellerBalance', $order)
            ->assertTableActionHidden('payFromResellerBalance', $plain)
            ->callTableAction('payFromResellerBalance', $order)
            ->assertNotified();

        $this->assertSame(1, ResellerBalanceVoucher::query()->count());
    }

    public function test_an_admin_order_already_with_the_courier_at_no_delivery_charge_can_be_paid(): void
    {
        $order = $this->codOrder();
        $order->forceFill([
            'shipping_fee' => 0, 'status' => 'processing',
            'delivery_status' => \App\Models\CourierBooking::STATUS_IN_TRANSIT,
        ])->save();
        $rate = (float) $order->items()->first()->reseller_base_price;
        $this->creditDeposit(5000);

        app(ResellerOwnCourierService::class)->payFromBalance($order->fresh());

        $order = $order->fresh();
        $this->assertSame($rate, (float) $order->total_amount);
        $this->assertSame(0.0, $order->courierCodAmount());
        $this->assertSame('processing', $order->status);
    }

    public function test_a_refused_payment_leaves_a_cash_on_delivery_order_as_it_was(): void
    {
        $order = $this->codOrder();
        $total = (float) $order->total_amount;
        $service = app(ResellerOwnCourierService::class);

        // Not enough balance: nothing about the order changes.
        $this->expectsValidation(fn () => $service->payFromBalance($order));
        $this->assertFalse($order->fresh()->reseller_zero_condition);
        $this->assertSame($total, (float) $order->fresh()->total_amount);
        $this->assertSame(500.0, (float) $order->items()->first()->unit_price);

        // The customer already paid the store something.
        $this->creditDeposit(5000);
        OrderPayment::query()->create([
            'company_id' => $this->company->getKey(), 'order_id' => $order->getKey(),
            'type' => OrderPayment::TYPE_ADVANCE, 'method' => 'cash', 'amount' => 50,
        ]);
        $this->expectsValidation(fn () => $service->payFromBalance($order->fresh()));
        $this->assertFalse($order->fresh()->reseller_zero_condition);
        $this->assertSame(0, ResellerBalanceVoucher::query()->count());
    }

    public function test_a_returned_or_cost_held_cash_on_delivery_order_cannot_be_paid(): void
    {
        $service = app(ResellerOwnCourierService::class);
        $this->creditDeposit(5000);

        $returned = $this->codOrder();
        $returned->forceFill(['delivery_status' => \App\Models\CourierBooking::STATUS_RETURNED])->save();
        $this->assertFalse($service->canPayFromBalance($returned->fresh()));

        $held = $this->codOrder();
        $service->takeCostFromBalance($held);
        $this->assertFalse($service->canPayFromBalance($held->fresh()));
    }

    public function test_a_delivered_order_is_paid_only_after_confirming_nothing_was_collected(): void
    {
        // The courier was told to collect nothing and then delivered (order ZZIN-20261221-1349).
        $order = $this->codOrder();
        $order->forceFill([
            'status' => Order::STATUS_COMPLETED, 'delivery_status' => \App\Models\CourierBooking::STATUS_DELIVERED,
        ])->save();
        $rate = (float) $order->items()->first()->reseller_base_price;
        $fee = (float) $order->shipping_fee;
        $this->creditDeposit(5000);
        $stock = StockMovement::query()->withoutGlobalScopes()->sum('quantity');
        $service = app(ResellerOwnCourierService::class);

        $this->expectsValidation(fn () => $service->payFromBalance($order->fresh()));
        $this->assertFalse($order->fresh()->reseller_zero_condition);

        $this->actAsStaff();
        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('payFromResellerBalance', ['nothing_collected' => false])
            ->assertHasActionErrors(['nothing_collected']);
        $this->assertSame(0, ResellerBalanceVoucher::query()->count());

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('payFromResellerBalance', ['nothing_collected' => true])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $order = $order->fresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame($rate + $fee, (float) $order->total_amount);
        $this->assertSame(0.0, (float) $order->due_amount);
        $this->assertSame($stock, StockMovement::query()->withoutGlobalScopes()->sum('quantity'));
        $this->assertSame(5000 - $rate - $fee, $service->depositBalance($this->reseller));
    }

    /** A cash-on-delivery order the reseller placed from the portal (store delivers, the customer pays on delivery). */
    protected function codOrder(): Order
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);

        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], [['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]], separate: true);
    }

    /** A zero-condition order whose payment is still waiting (no deposit at the time). */
    protected function unpaidOrder(): Order
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);

        return $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]);
    }

    /** Payable earnings (a delivered order's commission). */
    protected function earn(float $amount): void
    {
        $other = $this->placeZero([['product_id' => Product::query()->first()->getKey(), 'quantity' => 1, 'price' => 500]]);
        ResellerCommission::query()->create([
            'company_id' => $this->company->getKey(), 'order_id' => $other->getKey(), 'customer_id' => $this->reseller->getKey(),
            'sales_amount' => $amount, 'base_amount' => 0, 'amount' => $amount, 'status' => ResellerCommission::STATUS_PAYABLE, 'payable_at' => now(),
        ]);
    }

    protected function creditDeposit(float $amount): void
    {
        ResellerDepositEntry::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->reseller->getKey(),
            'type' => ResellerDepositEntry::TYPE_OVERPAYMENT, 'amount' => $amount,
        ]);
    }

    protected function makeReseller(string $phone): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$phone, 'phone' => $phone, 'reseller_status' => 'approved',
            'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop', 'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }

    protected function pickProduct(string $name, ?float $tier, int $stock, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'OC-'.Str::random(6),
            'price' => $price, 'sale_price' => $price, 'cost_price' => 200, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0,
            'tier_prices' => $tier === null ? [] : [['min_qty' => 1, 'price' => $tier]],
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => $stock]);
        ResellerProduct::query()->create([
            'customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true,
        ]);

        return $product->fresh();
    }
}
