<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\ProfitReport;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 profit report: sales/profit/delivered/returned count only this
 * reseller's orders and commission rows; another reseller's bigger
 * numbers never mix in.
 */
class ResellerPhase2ProfitReportTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    public function test_period_figures_count_only_own_orders_and_profit(): void
    {
        $this->company = $this->makeCompany();
        app(CompanyContext::class)->set($this->company);
        $a = $this->makeReseller('a');
        $b = $this->makeReseller('b');
        $buyer = $this->makeBuyer();

        $this->makeOrder($a, $buyer, Order::STATUS_COMPLETED, 1000, 200);
        $this->makeOrder($a, $buyer, Order::STATUS_RETURNED, 500, 0);
        $this->makeOrder($b, $buyer, Order::STATUS_COMPLETED, 90000, 9000);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        Livewire::test(ProfitReport::class)->assertOk();

        $thisMonth = (new ProfitReport)->periods()[0];
        $this->assertSame(1, $thisMonth['orders']);
        $this->assertSame(1, $thisMonth['delivered']);
        $this->assertSame(1, $thisMonth['returned']);
        $this->assertSame('50%', $thisMonth['return_rate']);
        $this->assertStringContainsString('200', $thisMonth['profit']);
        $this->assertStringNotContainsString('9,000', $thisMonth['profit']);
        $this->assertStringNotContainsString('90,000', $thisMonth['sales']);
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

    protected function makeOrder(Customer $reseller, Customer $buyer, string $status, float $total, float $profit): void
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
            'status' => $status,
            'source' => Order::SOURCE_STOREFRONT,
        ]);

        if ($profit > 0) {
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
}
