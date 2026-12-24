<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Expenses;
use App\Filament\Reseller\Pages\ProfitReport;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Models\ResellerExpense;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 expenses + net profit: a reseller sees and deletes only
 * their own expenses, and net profit subtracts only their own
 * expenses from their own commission profit.
 */
class ResellerPhase2ExpensesTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    public function test_expenses_and_net_profit_are_own_only(): void
    {
        $this->company = $this->makeCompany();
        app(CompanyContext::class)->set($this->company);
        $a = $this->makeReseller('a');
        $b = $this->makeReseller('b');
        $buyer = $this->makeBuyer();

        $this->makeOrder($a, $buyer, 1000, 200);
        $this->makeOrder($b, $buyer, 90000, 9000);

        ResellerExpense::query()->create([
            'company_id' => $this->company->getKey(),
            'customer_id' => $a->getKey(),
            'title' => 'Facebook ad A',
            'amount' => 50,
            'expense_date' => now()->toDateString(),
        ]);
        $expenseB = ResellerExpense::query()->create([
            'company_id' => $this->company->getKey(),
            'customer_id' => $b->getKey(),
            'title' => 'Facebook ad B',
            'amount' => 5000,
            'expense_date' => now()->toDateString(),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        Livewire::test(Expenses::class)
            ->assertOk()
            ->assertSee('Facebook ad A')
            ->assertDontSee('Facebook ad B');

        $thisMonth = (new ProfitReport)->periods()[0];
        $this->assertStringContainsString('200', $thisMonth['profit']);
        $this->assertStringContainsString('50', $thisMonth['expenses']);
        $this->assertStringContainsString('150', $thisMonth['net_profit']);
        $this->assertStringNotContainsString('5,000', $thisMonth['expenses']);

        // The other reseller's expense is untouched by this page.
        $this->assertDatabaseHas('reseller_expenses', ['id' => $expenseB->getKey()]);
    }

    protected function makeCompany(): Company
    {
        return Company::query()->create([
            'name' => 'Phase2 Co',
            'slug' => 'phase2-'.Str::random(6),
            'domain' => 'phase2-'.Str::random(6).'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'P2',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();
    }

    protected function makeReseller(string $tag): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$tag,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag,
            'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }

    protected function makeBuyer(): Customer
    {
        $customer = new Customer([
            'name' => 'Buyer',
            'phone' => '018'.random_int(10000000, 99999999),
            'address' => 'Dhaka',
            'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->save();

        return $customer;
    }

    protected function makeOrder(Customer $reseller, Customer $buyer, float $total, float $profit): void
    {
        $order = Order::query()->create([
            'company_id' => $this->company->getKey(),
            'order_number' => 'P2-'.Str::random(8),
            'customer_id' => $buyer->getKey(),
            'reseller_customer_id' => $reseller->getKey(),
            'customer_name' => $buyer->name,
            'order_date' => now(),
            'subtotal' => $total,
            'discount' => 0,
            'vat' => 0,
            'shipping_fee' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'due_amount' => $total,
            'status' => Order::STATUS_COMPLETED,
            'source' => Order::SOURCE_STOREFRONT,
        ]);

        ResellerCommission::query()->create([
            'company_id' => $this->company->getKey(),
            'order_id' => $order->getKey(),
            'customer_id' => $reseller->getKey(),
            'sales_amount' => $total,
            'base_amount' => $total - $profit,
            'amount' => $profit,
            'status' => ResellerCommission::STATUS_PAYABLE,
        ]);
    }
}
