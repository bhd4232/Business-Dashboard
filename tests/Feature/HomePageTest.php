<?php

namespace Tests\Feature;

use App\Filament\Pages\AllFigures;
use App\Filament\Pages\CourierMerchantDashboard;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\CustomerRiskProfiles\Pages\ListCustomerRiskProfiles;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Widgets\BackupHealthWidget;
use App\Filament\Widgets\BusinessOverview;
use App\Filament\Widgets\CourierHealthWidget;
use App\Filament\Widgets\CustomerRiskOverview;
use App\Filament\Widgets\HomeSummary;
use App\Filament\Widgets\HomeTodo;
use App\Filament\Widgets\SalesPurchaseTrend;
use App\Filament\Widgets\TopBusinessPerformers;
use App\Models\Company;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The clean home page (owner approved the mockup 2026-12-26): four figures,
 * the work that is waiting and one chart. Nothing the old home page showed is
 * gone: the other figures are on the "All figures" tab, courier and risk
 * figures on their own pages.
 */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_holds_the_figures_the_waiting_work_and_one_chart(): void
    {
        $this->signIn('super_admin');

        $widgets = app(Dashboard::class)->getWidgets();

        // The backup cards are there only while a backup needs attention.
        $this->assertSame(
            [HomeSummary::class, HomeTodo::class, SalesPurchaseTrend::class],
            array_values(array_diff($widgets, [BackupHealthWidget::class])),
        );
    }

    public function test_the_four_figures_and_no_more(): void
    {
        $this->signIn('super_admin');

        Livewire::test(HomeSummary::class)
            ->assertSee(['Today Sales', 'Collected today', 'Customer Due', 'Account Balance'])
            ->assertDontSee('Supplier Payable')
            ->assertDontSee('Coming Soon Products');
    }

    public function test_the_other_figures_are_on_the_all_figures_tab(): void
    {
        $this->signIn('super_admin');

        $this->get(AllFigures::getUrl())
            ->assertOk()
            ->assertSeeLivewire(BusinessOverview::class)
            ->assertSeeLivewire(TopBusinessPerformers::class);
    }

    public function test_courier_and_risk_figures_are_with_their_own_pages(): void
    {
        $this->signIn('super_admin');

        // The courier page shows the health cards only when something needs a look.
        $this->get(CourierMerchantDashboard::getUrl())->assertOk()->assertDontSeeLivewire(CourierHealthWidget::class);

        CourierProvider::query()->create(['name' => 'Failing Courier', 'driver' => 'steadfast', 'is_active' => true])
            ->forceFill(['sync_failure_count' => 3])->save();

        $this->get(CourierMerchantDashboard::getUrl())->assertOk()->assertSeeLivewire(CourierHealthWidget::class);
        Livewire::test(CourierHealthWidget::class, ['problemsOnly' => true])
            ->assertSee('Providers With Sync Errors')
            ->assertDontSee('Active Deliveries');
        Livewire::test(ListCustomerRiskProfiles::class)->assertSeeLivewire(CustomerRiskOverview::class);
    }

    public function test_the_to_do_list_counts_what_is_waiting_and_opens_exactly_that(): void
    {
        $this->signIn('super_admin');
        $this->assertSame([], HomeTodo::rows());

        $website = $this->order(['source' => Order::SOURCE_STOREFRONT, 'status' => Order::STATUS_DRAFT]);
        $typedByStaff = $this->order(['status' => Order::STATUS_DRAFT]);
        $toBook = $this->order(['status' => Order::STATUS_CONFIRMED]);
        $pickup = $this->order(['status' => Order::STATUS_CONFIRMED, 'delivery_method' => Order::DELIVERY_PICKUP]);
        Product::query()->create(['name' => 'Low One', 'sku' => 'LOW-1', 'unit' => 'pcs', 'price' => 10, 'sale_price' => 10, 'cost_price' => 5, 'stock' => 1, 'reorder_level' => 5]);

        $rows = HomeTodo::rows();

        $this->assertSame(['web_orders', 'courier', 'low_stock'], array_keys($rows));
        $this->assertSame(['1', '1', '1'], array_column($rows, 'count'));

        Livewire::test(HomeTodo::class)->assertSee(['Website orders to confirm', 'Orders to book with a courier', 'Products low on stock']);

        // Each row opens a list holding exactly what it counted.
        foreach (['web_orders' => ['website_pending', $website], 'courier' => ['not_booked', $toBook]] as $key => [$filter, $expected]) {
            parse_str((string) parse_url($rows[$key]['url'], PHP_URL_QUERY), $query);
            $this->assertSame([$filter], array_keys($query['filters']));

            Livewire::test(ListOrders::class)
                ->filterTable($filter)
                ->assertCanSeeTableRecords([$expected])
                ->assertCanNotSeeTableRecords(array_values(array_filter(
                    [$website, $typedByStaff, $toBook, $pickup],
                    fn (Order $order): bool => ! $order->is($expected),
                )));
        }
    }

    public function test_a_row_shows_only_to_someone_who_may_open_its_list(): void
    {
        $this->signIn('super_admin');
        $this->order(['source' => Order::SOURCE_STOREFRONT, 'status' => Order::STATUS_DRAFT]);
        Product::query()->create(['name' => 'Low One', 'sku' => 'LOW-1', 'unit' => 'pcs', 'price' => 10, 'sale_price' => 10, 'cost_price' => 5, 'stock' => 1, 'reorder_level' => 5]);

        $this->signIn('inventory_staff');

        $this->assertSame(['low_stock'], array_keys(HomeTodo::rows()));
    }

    /** @param  array<string, mixed>  $attributes */
    private function order(array $attributes): Order
    {
        $customer = Customer::query()->firstOrCreate(['phone' => '01700000009'], ['name' => 'Home Customer']);

        return Order::query()->create(['customer_id' => $customer->getKey(), 'order_date' => now()->toDateString(), 'total_amount' => 100, ...$attributes]);
    }

    private function signIn(string $role): User
    {
        $company = Company::defaultCompany();
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);
        $this->actingAs($user);
        app(CompanyContext::class)->set($company);

        return $user;
    }
}
