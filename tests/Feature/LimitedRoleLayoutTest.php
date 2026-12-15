<?php

namespace Tests\Feature;

use App\Filament\Resources\Vouchers\Support\VoucherListData;
use App\Filament\Widgets\BusinessOverview;
use App\Filament\Widgets\SalesPurchaseTrend;
use App\Filament\Widgets\TopBusinessPerformers;
use App\Models\Company;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Voucher;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * QA matrix "Limited role": what a Manager and a Sales Staff user actually see
 * on the admin dashboard and navigation must match their permissions, and no
 * visible card or link may lead to a 403 page.
 */
class LimitedRoleLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->first() ?? Company::query()->create([
            'name' => 'Role Audit Company',
            'slug' => 'role-audit-company',
            'invoice_prefix' => 'RAC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        app(CompanyContext::class)->set($company);
    }

    public function test_sales_staff_dashboard_only_shows_cards_their_permissions_open(): void
    {
        $sales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        $this->actingAs($sales);
        $widget = $this->businessOverviewProbe($sales);

        $this->assertSame([
            'Today Sales',
            'Storefront Pending',
            'Customer Payments',
            'Customer Due',
            'Low Stock Items',
            'Coming Soon Products',
        ], array_map(fn ($stat) => $stat->getLabel(), $widget->statsForTest()));

        // The Account Balance link is gone because /admin/finance/accounts is forbidden.
        $this->assertFalse(array_filter(
            $widget->statsForTest(),
            fn ($stat) => $stat->getLabel() === 'Account Balance',
        ) !== []);

        Livewire::actingAs($sales)
            ->test(BusinessOverview::class)
            ->assertSee('Today Sales')
            ->assertSee('Customer Due')
            ->assertSee('Low Stock Items')
            ->assertDontSee('Today Purchases')
            ->assertDontSee('Purchases in progress')
            ->assertDontSee('Supplier Payments')
            ->assertDontSee('Today Expenses')
            ->assertDontSee('Supplier Payable')
            ->assertDontSee('Account Balance')
            ->assertSeeHtml('--cols-default: repeat(2, minmax(0, 1fr))')
            ->assertSeeHtml('--cols-lg: repeat(3, minmax(0, 1fr))')
            ->assertSeeHtml('--cols-xl: repeat(6, minmax(0, 1fr))');
    }

    public function test_manager_dashboard_keeps_all_business_overview_cards(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);

        $this->actingAs($manager);
        $widget = $this->businessOverviewProbe($manager);

        $this->assertSame([
            'Today Sales',
            'Storefront Pending',
            'Today Purchases',
            'Purchases in progress',
            'Customer Payments',
            'Supplier Payments',
            'Today Expenses',
            'Customer Due',
            'Supplier Payable',
            'Account Balance',
            'Low Stock Items',
            'Coming Soon Products',
        ], array_map(fn ($stat) => $stat->getLabel(), $widget->statsForTest()));

        $accountBalance = collect($widget->statsForTest())
            ->first(fn ($stat) => $stat->getLabel() === 'Account Balance');

        $this->assertStringContainsString('/admin/finance/accounts', (string) $accountBalance?->getUrl());
    }

    public function test_hidden_business_overview_actions_are_forbidden_when_called_directly(): void
    {
        $sales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $this->actingAs($sales);
        $widget = $this->businessOverviewProbe($sales);

        foreach (['viewTodayPurchasesAction', 'viewPurchasesInProgressAction', 'viewSupplierPaymentsAction', 'viewTodayExpensesAction', 'viewSupplierPayableAction'] as $method) {
            try {
                $widget->{$method}();
                $this->fail($method.' should be forbidden for sales staff.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode(), $method);
            }
        }
    }

    public function test_customer_payments_drilldown_hides_the_accounts_only_see_all_link_for_sales_staff(): void
    {
        $sales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        $html = Livewire::actingAs($sales)
            ->test(BusinessOverview::class)
            ->mountAction('viewCustomerPayments')
            ->getMountedActionModalHtml();

        $this->assertStringNotContainsString('Open transaction ledger', $html);
        $this->assertStringNotContainsString('/admin/finance/transaction-ledgers', $html);
    }

    public function test_sales_staff_top_performers_hides_the_supplier_card_and_keeps_a_two_column_grid(): void
    {
        $sales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        Livewire::actingAs($sales)
            ->test(TopBusinessPerformers::class)
            ->assertSee('Top Products')
            ->assertSee('Top Customers')
            ->assertDontSee('Top Suppliers')
            ->assertSee('Best products and customers by confirmed business activity.')
            ->assertSeeHtml('zz-performers__grid--2');
    }

    public function test_manager_top_performers_keeps_all_three_cards(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);

        Livewire::actingAs($manager)
            ->test(TopBusinessPerformers::class)
            ->assertSee('Top Products')
            ->assertSee('Top Customers')
            ->assertSee('Top Suppliers')
            ->assertSee('Best products, customers, and suppliers by confirmed business activity.')
            ->assertSeeHtml('zz-performers__grid--3');
    }

    public function test_dashboard_group_notes_follow_what_the_role_can_see(): void
    {
        $sales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($sales)
            ->get('/admin')
            ->assertOk()
            ->assertSee("Today's confirmed trade, payments, dues and stock alerts.")
            ->assertSee('The products and customers carrying the business.')
            ->assertSee('Courier movement that keeps deliveries on track.')
            ->assertDontSee('Confirmed sales and purchases today, with payments, dues and balances.')
            ->assertDontSee('The products, customers and suppliers carrying the business.')
            ->assertDontSee('backup checks that keep the data safe')
            ->assertDontSee('/admin/purchasing/purchases')
            ->assertDontSee('/admin/finance/accounts')
            ->assertDontSee('/admin/investments/investors');

        $this->actingAs($manager)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Confirmed sales and purchases today, with payments, dues and balances.')
            ->assertSee('The products, customers and suppliers carrying the business.')
            ->assertSee('Courier movement that keeps deliveries on track.')
            ->assertDontSee('backup checks that keep the data safe')
            ->assertDontSee('/admin/settings/users');

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Courier movement and the backup checks that keep the data safe.');
    }

    public function test_forbidden_admin_pages_stay_forbidden_for_limited_roles(): void
    {
        $sales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);

        foreach (['/admin/purchasing/purchases', '/admin/finance/accounts', '/admin/settings/users', '/admin/settings/backups', '/admin/investments/investors', '/admin/ads/meta-ads-dashboard'] as $url) {
            $this->actingAs($sales)->get($url)->assertForbidden();
        }

        foreach (['/admin/settings/users', '/admin/settings/backups'] as $url) {
            $this->actingAs($manager)->get($url)->assertForbidden();
        }

        $this->actingAs($manager)->get('/admin/purchasing/purchases')->assertOk();
        $this->actingAs($manager)->get('/admin/finance/accounts')->assertOk();
    }

    public function test_voucher_cards_and_tabs_only_count_the_sales_staff_members_own_vouchers(): void
    {
        $company = Company::query()->firstOrFail();
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $sales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        foreach ([
            [$manager, 'VC-OTHER-PENDING', Voucher::STATUS_PENDING],
            [$manager, 'VC-OTHER-VERIFIED', Voucher::STATUS_VERIFIED],
            [$sales, 'VC-OWN-PENDING', Voucher::STATUS_PENDING],
        ] as [$owner, $number, $status]) {
            Voucher::query()->create([
                'company_id' => $company->getKey(),
                'voucher_number' => $number,
                'type' => Voucher::TYPE_CREDIT,
                'status' => $status,
                'transaction_type' => 'customer_payment',
                'amount' => 500,
                'currency' => 'BDT',
                'submitted_by' => $owner->getKey(),
                'purpose' => 'Role audit',
            ]);
        }

        $this->actingAs($sales);
        $cards = collect(VoucherListData::cards())->keyBy('label');

        $this->assertSame('1', $cards['Pending']['value']);
        $this->assertSame('0', $cards['Verified']['value']);
        $this->assertSame('0', $cards['Paid']['value']);
        $this->assertSame('1', $cards['This month']['value']);

        Livewire::test(\App\Filament\Resources\Vouchers\Pages\ListVouchers::class)
            ->assertSee('VC-OWN-PENDING')
            ->assertDontSee('VC-OTHER-PENDING')
            ->assertDontSee('VC-OTHER-VERIFIED');

        $tabs = Livewire::test(\App\Filament\Resources\Vouchers\Pages\ListVouchers::class)->instance()->getTabs();
        $this->assertSame('1', (string) $tabs['all']->getBadge());
        $this->assertSame('1', (string) $tabs['pending']->getBadge());
        $this->assertSame('0', (string) $tabs['verified']->getBadge());

        $this->actingAs($manager);
        $managerCards = collect(VoucherListData::cards())->keyBy('label');
        $this->assertSame('2', $managerCards['Pending']['value']);
        $this->assertSame('1', $managerCards['Verified']['value']);
        $this->assertSame('3', $managerCards['This month']['value']);
    }

    public function test_a_dashboard_only_custom_role_gets_the_desk_band_without_business_widgets(): void
    {
        UserRole::query()->create([
            'name' => 'Desk Viewer',
            'slug' => 'desk_viewer',
            'permissions' => ['dashboard.view'],
            'is_active' => true,
        ]);
        $viewer = User::factory()->create(['role' => 'desk_viewer', 'is_active' => true]);

        $this->actingAs($viewer);

        $this->assertFalse(BusinessOverview::canView());
        $this->assertFalse(TopBusinessPerformers::canView());
        $this->assertFalse(SalesPurchaseTrend::canView());

        $this->get('/admin')
            ->assertOk()
            ->assertSee('zz-desk-hero', false)
            ->assertDontSee('Money today')
            ->assertDontSee('The last six months')
            ->assertDontSee('Top performers');
    }

    private function businessOverviewProbe(User $user): object
    {
        $this->actingAs($user);

        return new class extends BusinessOverview
        {
            /** @return array<int, \Filament\Widgets\StatsOverviewWidget\Stat> */
            public function statsForTest(): array
            {
                return $this->getStats();
            }
        };
    }
}
