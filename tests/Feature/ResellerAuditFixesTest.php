<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Auth\Apply;
use App\Filament\Reseller\Pages\Customers;
use App\Filament\Reseller\Pages\Dashboard;
use App\Filament\Reseller\Pages\ProfitReport;
use App\Filament\Reseller\Pages\Team;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Resellers\Pages\ListResellers;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FundSource;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerStaff;
use App\Models\User;
use App\Reports\Figures\ProfitStatement;
use App\Reports\Figures\SalesFigures;
use App\Services\CompanyContext;
use App\Services\ProductTrashService;
use App\Services\ReportService;
use App\Services\ResellerBalanceStatementService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderImportService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use App\Services\VoucherService;
use App\Support\MoneyFormatter;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** What the reseller audit of 2026-12-24 found and fixed: balances, the company's profit, Trash, a switched-off reseller, permissions. */
class ResellerAuditFixesTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->withoutVite();
        $this->buildTeam('audit.example.test');
    }

    // ------------------------------------------------------------ balances

    public function test_cancelling_a_lowered_order_gives_back_exactly_what_it_took_from_the_earnings(): void
    {
        $lamp = $this->product('Lamp', 200);
        $this->deliver($this->order($this->leader, $lamp, 5));
        $before = $this->balance($this->leader);
        $order = $this->fromBalance($this->leader, $lamp, 4);
        $this->assertSame($before - (float) $order->total_amount, $this->balance($this->leader));

        app(ResellerOrderPlacementService::class)->updateOrder($this->leader, $order, ['name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Dhaka, Mirpur 10, Road 5'], [
            ['item_id' => $order->items()->sole()->getKey(), 'quantity' => 1, 'price' => 1000],
        ]);
        $this->assertSame($before - (float) $order->fresh()->total_amount, $this->balance($this->leader));

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);
        $this->assertSame($before, $this->balance($this->leader));
        $order->fresh()->touch();
        $this->assertSame($before, $this->balance($this->leader));
    }

    /** Owner rule 2026-12-25: money an order took from the withdrawable earnings goes back there, not to the deposit. */
    public function test_a_lowered_order_paid_from_the_earnings_gives_the_surplus_back_to_the_earnings(): void
    {
        $lamp = $this->product('Lamp', 200);
        $this->deliver($this->order($this->leader, $lamp, 5));
        $before = $this->available($this->leader);
        $order = $this->fromBalance($this->leader, $lamp, 4);
        $first = (float) $order->total_amount;

        $quote = app(ResellerOrderPlacementService::class)->quoteEdit($this->leader, $order, [['item_id' => $order->items()->sole()->getKey(), 'quantity' => 1, 'price' => 1000]]);
        $this->assertSame(round($first - $quote['total'], 2), $quote['credit_now']);
        $this->assertSame($quote['credit_now'], $quote['credit_earnings']);

        $this->changeQuantity($order, 1);
        $order = $order->fresh();
        $total = (float) $order->total_amount;

        $this->assertLessThan($first, $total);
        $this->assertSame(0.0, $this->deposit($this->leader));
        $this->assertSame(round($before - $total, 2), $this->available($this->leader));
        $this->assertSame(round($first - $total, 2), app(ResellerOwnCourierService::class)->earningsReturnedFrom($order));
        $this->assertSame('verified', app(ResellerOwnCourierService::class)->paymentState($order->load('resellerAdvancePayments')));
        // The order holds exactly its new total, in the payments and in the Payments History.
        $this->assertSame([$total, $total, 0.0], [(float) $order->resellerAdvancePayments->sole()->amount, (float) $order->paid_amount, (float) $order->due_amount]);

        // The same edit again gives nothing twice, and the statement ends at the same balance.
        $this->changeQuantity($order, 1);
        $this->assertSame(round($before - $total, 2), $this->available($this->leader));
        $this->assertSame($this->available($this->leader), app(ResellerBalanceStatementService::class)->build($this->leader->fresh())['earnings']);

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);
        $this->assertSame([0.0, $before], [$this->deposit($this->leader), $this->available($this->leader)]);
    }

    public function test_a_lowered_order_paid_from_both_fills_the_earnings_first_and_then_the_deposit(): void
    {
        $lamp = $this->product('Lamp', 200);
        $this->deliver($this->order($this->leader, $lamp, 5));
        $this->topUp($this->leader, 500);
        $before = $this->available($this->leader);
        $order = $this->fromBalance($this->leader, $lamp, 4);
        $fromEarnings = round($before - $this->available($this->leader), 2);
        $this->assertSame(0.0, $this->deposit($this->leader));
        $this->assertGreaterThan(0.0, $fromEarnings);

        $this->changeQuantity($order, 1);
        $order = $order->fresh();
        $surplus = round($fromEarnings + 500 - (float) $order->total_amount, 2);
        $this->assertGreaterThan($fromEarnings, $surplus);

        $this->assertSame($before, $this->available($this->leader));
        $this->assertSame(round($surplus - $fromEarnings, 2), $this->deposit($this->leader));
        $this->assertSame((float) $order->total_amount, app(ResellerOwnCourierService::class)->verifiedAmount($order));
        // Nothing of the order is paid from the earnings any more.
        $this->assertFalse($order->resellerAdvancePayments->contains('gateway', ResellerOwnCourierService::GATEWAY_EARNINGS));

        $order->update(['status' => Order::STATUS_CANCELLED]);
        $this->assertSame([500.0, $before], [$this->deposit($this->leader), $this->available($this->leader)]);
    }

    public function test_a_cancelled_order_paid_partly_from_each_gives_both_parts_back_once(): void
    {
        $lamp = $this->product('Lamp', 200);
        $this->deliver($this->order($this->leader, $lamp, 5));
        $this->topUp($this->leader, 300);
        $before = [$this->deposit($this->leader), $this->available($this->leader)];
        $order = $this->fromBalance($this->leader, $lamp, 3);
        $this->assertSame(0.0, $this->deposit($this->leader));
        $this->assertLessThan($before[1], $this->available($this->leader));

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);

        $this->assertSame($before, [$this->deposit($this->leader), $this->available($this->leader)]);
    }

    public function test_a_withdrawal_of_nothing_or_less_is_refused(): void
    {
        $this->deliver($this->order($this->leader, $this->product('Lamp', 200)));

        foreach ([0.0, -500.0, 0.004] as $amount) {
            $this->assertNull(app(ResellerCommissionService::class)->requestPayout($this->leader, $amount, 'bkash', '01'));
        }

        $this->assertSame([0, 800.0], [ResellerPayoutRequest::query()->count(), $this->available($this->leader)]);
    }

    public function test_an_edit_may_not_push_the_discount_onto_the_stores_part(): void
    {
        $order = $this->order($this->leader, $this->product('Lamp', 200), 1, 500);
        $order->update(['discount' => 150]);
        $line = $order->items()->sole()->getKey();
        $edit = fn (float $price) => app(ResellerOrderPlacementService::class)->updateOrder($this->leader, $order->fresh(), ['name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Dhaka, Mirpur 10, Road 5'], [['item_id' => $line, 'quantity' => 1, 'price' => $price]]);

        try {
            $edit(300);
            $this->fail('A price below the discount was taken.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('has a discount of', implode(' ', $exception->errors()['data.items']));
        }

        // At least the discount left as profit: allowed, and the store still gets its price and the delivery charge.
        $edit(350);
        $order = $order->fresh();
        $this->assertSame([200.0 + (float) $order->shipping_fee, 0.0], [(float) $order->total_amount, (float) ResellerCommission::query()->where('order_id', $order->getKey())->value('amount')]);
    }

    // ------------------------------------------------------------ trash

    public function test_an_order_in_trash_earns_nobody_anything_until_it_is_restored(): void
    {
        $order = $this->deliver($this->order($this->member, $this->product('Lamp', 200)));
        $earned = fn (): array => [$this->available($this->member), $this->available($this->leader)];
        $this->assertSame([780.0, 20.0], $earned());

        $order->delete();
        $this->assertSame([0.0, 0.0], $earned());

        Order::withTrashed()->findOrFail($order->getKey())->restore();
        $this->assertSame([780.0, 20.0], $earned());
    }

    public function test_an_order_paid_from_the_balance_is_cancelled_before_it_goes_to_trash(): void
    {
        $lamp = $this->product('Lamp', 200);
        $this->topUp($this->leader, 1000);
        $order = $this->fromBalance($this->leader, $lamp, 1);
        $plain = $this->order($this->leader, $lamp);
        $this->asStaff();

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('delete', ['confirmation' => $order->order_number])
            ->assertNotified(__('Not deleted'));
        $this->assertNotSoftDeleted($order);
        Livewire::test(ListOrders::class)->selectTableRecords([$order->getKey(), $plain->getKey()])
            ->callAction(TestAction::make('delete')->table()->bulk(), ['confirmation' => 'DELETE']);
        $this->assertNotSoftDeleted($order);
        $this->assertSoftDeleted($plain);
        $this->assertStringContainsString($order->order_number, implode(' ', app(ProductTrashService::class)->blockers($lamp)));

        $order->fresh()->update(['status' => Order::STATUS_CANCELLED]);
        $order->fresh()->delete();
        $this->assertSoftDeleted($order);
        $this->assertSame(1000.0, $this->balance($this->leader));
    }

    // ------------------------------------------------------------ the company's books

    public function test_a_withdrawal_is_not_a_second_cost_and_the_leaders_share_is_a_cost_once(): void
    {
        $order = $this->deliver($this->order($this->member, $this->product('Lamp', 200)));
        $figures = fn (): SalesFigures => new SalesFigures(now()->startOfDay(), now()->endOfDay());
        $before = $figures()->totals();
        // The buyer pays 1000 + delivery; the store keeps 200 of it, which cost it 20.
        $this->assertSame(800.0, $before['commission']);
        $this->assertSame(180.0 + (float) $order->shipping_fee, $before['net_profit'] + $before['order_cost']);
        $export = collect(app(ReportService::class)->profitForExport(now()->startOfDay(), now()->endOfDay()));
        $this->assertSame($before['net_profit'], round($export->sum('profit'), 2));

        $this->pay($this->member, 500);

        $after = $figures()->totals();
        $this->assertSame([$before['net_profit'], 0.0, 500.0], [$after['net_profit'], $after['expenses'], $after['reseller_payouts']]);
        $this->assertSame([], $figures()->expensesByCategory());
        $this->assertStringContainsString(MoneyFormatter::currency(500), collect(ProfitStatement::lines($after))->pluck('note')->implode(' '));

        // An ordinary expense in the same category still counts.
        Expense::query()->create(['company_id' => $this->company->getKey(), 'expense_category_id' => ExpenseCategory::query()->value('id'), 'account_id' => Account::query()->value('id'), 'amount' => 70, 'expense_date' => now()->toDateString()]);
        $this->assertSame([70.0, $before['net_profit'] - 70.0], [$figures()->totals()['expenses'], $figures()->totals()['net_profit']]);
    }

    // ------------------------------------------------------------ the reseller's own reports

    public function test_the_profit_report_counts_delivered_orders_and_takes_off_the_return_charge(): void
    {
        $this->settings(['reseller_return_charge' => 60]);
        $lamp = $this->product('Lamp', 200);
        $this->order($this->leader, $lamp)->update(['delivery_status' => 'delivered']);
        $this->order($this->leader, $lamp)->update(['status' => Order::STATUS_COMPLETED]);
        $this->order($this->leader, $lamp)->update(['status' => Order::STATUS_RETURNED]);
        $this->asPortal($this->leader);

        $month = app(ProfitReport::class)->periods()[0];

        $this->assertSame([2, 1, '33%'], [$month['delivered'], $month['returned'], $month['return_rate']]);
        $this->assertSame([MoneyFormatter::screenCurrency(60, 'BDT'), MoneyFormatter::screenCurrency(1540, 'BDT')], [$month['return_cost'], $month['net_profit']]);
        Livewire::test(ProfitReport::class)->assertOk()->assertSee(__('Return cost'));
        $this->assertSame(2, (int) Livewire::test(Customers::class)->instance()->getTableRecords()->first()->own_completed_count);
        $this->assertSame(0, app(Dashboard::class)->waitingForDeliveryCount());
    }

    // ------------------------------------------------------------ a reseller who is switched off

    public function test_a_switched_off_reseller_loses_the_store_the_orders_and_the_way_back_in(): void
    {
        $order = $this->order($this->leader, $this->product('Lamp', 200));
        $store = 'http://audit.example.test/store/'.$this->leader->reseller_slug;
        $print = 'http://reseller.audit.example.test/portal/orders/'.$order->getKey().'/print';
        $this->get($store)->assertOk();
        $this->actingAs($this->leader->fresh(), 'customer')->get($print)->assertOk();

        $this->leader->update(['is_active' => false]);

        $this->get($store)->assertNotFound();
        $this->actingAs($this->leader->fresh(), 'customer')->get($print)->assertNotFound();
        app(CompanyContext::class)->set($this->company);
        (new ReflectionMethod(Apply::class, 'handleRegistration'))->invoke(new Apply, [
            'name' => 'Leader Lima', 'business_name' => 'Lima Shop', 'phone' => $this->leader->phone, 'password' => 'New-password-1',
        ]);
        $this->assertFalse($this->leader->fresh()->is_active);
        // What they earned stays theirs.
        $this->deliver($order);
        $this->assertSame(800.0, $this->available($this->leader));
    }

    // ------------------------------------------------------------ who may do what

    public function test_staff_who_may_only_look_cannot_approve_reject_or_give_a_level(): void
    {
        $this->member->update(['reseller_status' => 'pending']);
        $this->asStaff('accountant');
        Livewire::test(ListResellers::class)
            ->assertTableActionHidden('approve', $this->member)
            ->assertTableActionHidden('reject', $this->leader)
            ->assertActionHidden(TestAction::make('approveSelected')->table()->bulk())
            ->assertActionHidden(TestAction::make('rejectSelected')->table()->bulk())
            ->assertActionHidden(TestAction::make('setLevel')->table()->bulk());

        $this->asStaff();
        Livewire::test(ListResellers::class)->callTableAction('approve', $this->member);
        $this->assertSame('approved', $this->member->fresh()->reseller_status);
    }

    public function test_rejecting_many_does_not_show_an_old_reason_again(): void
    {
        $this->member->update(['reseller_status' => 'pending', 'reseller_rejection_reason' => 'Old reason']);
        $this->asStaff();

        Livewire::test(ListResellers::class)->selectTableRecords([$this->member->getKey()])->callAction(TestAction::make('rejectSelected')->table()->bulk());

        $this->assertSame(['rejected', null], array_values($this->member->fresh()->only(['reseller_status', 'reseller_rejection_reason'])));
    }

    public function test_a_staff_login_needs_a_new_number_in_any_spelling_and_its_owner_cannot_take_over_a_resellers_account(): void
    {
        $this->asPortal($this->leader);
        $add = fn (string $phone, array $extra = []) => Livewire::test(Team::class)->callAction(TestAction::make('addStaff')->table(), $extra + ['name' => 'Staff', 'phone' => $phone, 'password' => 'staff-password']);

        $add('+88 01711-000002');
        $this->assertSame(0, ResellerStaff::query()->count());
        $add('+88 01733-000009');
        $staff = Customer::query()->where('phone', '01733000009')->sole();
        $row = ResellerStaff::query()->sole();

        Livewire::test(Team::class)->callAction(TestAction::make('resetStaffPassword')->table($row), ['password' => 'second-password']);
        $this->assertTrue(Hash::check('second-password', $staff->fresh()->password));

        $staff->update(['reseller_status' => 'approved']);
        Livewire::test(Team::class)->callAction(TestAction::make('resetStaffPassword')->table($row), ['password' => 'third-password'])
            ->assertNotified(__('This person now has a reseller account of their own, so you cannot change their password.'));
        $this->assertTrue(Hash::check('second-password', $staff->fresh()->password));
    }

    // ------------------------------------------------------------ twice, or too often

    public function test_a_file_being_imported_is_not_taken_a_second_time(): void
    {
        $lamp = $this->product('Lamp', 200);
        $file = "name,phone,address,sku,quantity\nKarim,01800000001,\"Mirpur, Dhaka\",{$lamp->sku},1\n";
        // The first click is still working on it.
        Cache::add('reseller-order-import:'.$this->leader->getKey().':'.hash('sha256', $file), true, 600);

        try {
            app(ResellerOrderImportService::class)->import($this->leader, $file);
            $this->fail('The file was taken twice.');
        } catch (ValidationException) {
            $this->assertSame(0, Order::query()->count());
        }

        // A file with a mistake may be sent again at once.
        $wrong = "name,phone,address,sku,quantity\nKarim,01800000001,\"Mirpur, Dhaka\",LATER,1\n";
        try {
            app(ResellerOrderImportService::class)->import($this->leader, $wrong);
        } catch (ValidationException) {
        }
        $lamp->update(['sku' => 'LATER']);
        $this->assertSame(1, app(ResellerOrderImportService::class)->import($this->leader, $wrong));
    }

    public function test_the_open_application_form_stops_after_a_few_tries(): void
    {
        $this->withoutMiddleware([ValidateCsrfToken::class, PreventRequestForgery::class]);
        $codes = [];

        for ($i = 0; $i < 12; $i++) {
            $codes[] = $this->post('http://audit.example.test/reseller', ['name' => 'S', 'phone' => '017130000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'business_name' => 'B'])->status();
        }

        $this->assertSame([302, 429, 429], [$codes[9], $codes[10], $codes[11]]);
    }

    // ------------------------------------------------------------ helpers

    protected function fromBalance(Customer $reseller, $product, int $quantity): Order
    {
        return app(ResellerOrderPlacementService::class)->place(
            $reseller,
            ['name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Dhaka, Mirpur 10, Road 5', 'note' => null],
            [['product_id' => $product->getKey(), 'quantity' => $quantity, 'price' => 1000]],
            null,
            ['payment_method_id' => ResellerOwnCourierService::BALANCE],
            separate: true,
        )->fresh();
    }

    protected function changeQuantity(Order $order, int $quantity): void
    {
        app(ResellerOrderPlacementService::class)->updateOrder($this->leader, $order->fresh(), ['name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Dhaka, Mirpur 10, Road 5'], [
            ['item_id' => $order->items()->sole()->getKey(), 'quantity' => $quantity, 'price' => 1000],
        ]);
    }

    protected function available(Customer $reseller): float
    {
        return app(ResellerCommissionService::class)->balances($reseller->fresh())['available'];
    }

    protected function deposit(Customer $reseller): float
    {
        return app(ResellerOwnCourierService::class)->depositBalance($reseller);
    }

    protected function balance(Customer $reseller): float
    {
        return round($this->deposit($reseller) + $this->available($reseller), 2);
    }

    /** A withdrawal asked for, and its voucher approved: the payout's expense is booked. */
    protected function pay(Customer $reseller, float $amount): void
    {
        $user = $this->asStaff();
        $account = Account::query()->create(['name' => 'bKash', 'type' => 'bank', 'opening_balance' => 100000]);
        $fund = FundSource::query()->create(['name' => 'Payouts', 'type' => 'owner_investment', 'account_id' => $account->getKey()]);
        $category = ExpenseCategory::query()->create(['name' => 'Reseller commission', 'slug' => 'reseller-commission', 'is_active' => true]);
        $request = app(ResellerCommissionService::class)->requestPayout($reseller, $amount, 'bkash', '01');
        $request->voucher->update(['fund_source_id' => $fund->getKey(), 'account_id' => $account->getKey(), 'expense_category_id' => $category->getKey(), 'transaction_id' => 'T1']);
        app(VoucherService::class)->approve($request->voucher, $user);
        $this->assertSame(1, Expense::query()->count());
    }

    protected function asStaff(string $role = 'super_admin'): User
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey()]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);

        return $user;
    }
}
