<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Dashboard;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 1 dashboard: today's sales, pending (confirmed+processing) count and
 * the last-7-days sales series, isolated between two resellers of the SAME
 * company.
 */
class ResellerPhase1DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_today_pending_and_last7_only_count_own_accounted_orders(): void
    {
        $company = $this->makeCompany();
        $a = $this->makeReseller($company, 'a');
        $b = $this->makeReseller($company, 'b');
        $buyer = $this->makeBuyer($company);

        // A: today confirmed 500 (pending + today), today cancelled 999 (ignored),
        // yesterday processing 300 (pending + last7, not today).
        $this->makeOrder($company, $a, $buyer, 'A-TODAY', Order::STATUS_CONFIRMED, 500, now());
        $this->makeOrder($company, $a, $buyer, 'A-CANCEL', Order::STATUS_CANCELLED, 999, now());
        $this->makeOrder($company, $a, $buyer, 'A-YDAY', Order::STATUS_PROCESSING, 300, now()->subDay());
        $this->makeOrder($company, $a, $buyer, 'A-DRAFT', Order::STATUS_DRAFT, 700, now());
        // B (same company): today confirmed 5000 must never leak into A's figures.
        $this->makeOrder($company, $b, $buyer, 'B-TODAY', Order::STATUS_CONFIRMED, 5000, now());

        app(CompanyContext::class)->set($company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        $page = new Dashboard;
        $kpis = $page->kpis();

        $this->assertSame(1, $kpis['today']['orders']);
        $this->assertSame(500.0, $kpis['today']['sales']);
        $this->assertSame(2, $page->pendingOrdersCount());
        $this->assertCount(7, $kpis['last7']['labels']);
        $this->assertCount(7, $kpis['last7']['sales']);
        $this->assertSame(800.0, $kpis['last7']['total']);
        $this->assertSame(500.0, $kpis['last7']['sales'][6]);
    }

    protected function makeCompany(): Company
    {
        return Company::query()->create([
            'name' => 'Phase1 Co',
            'slug' => 'phase1-'.Str::random(6),
            'domain' => 'phase1-'.Str::random(6).'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'P1',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();
    }

    protected function makeReseller(Company $company, string $tag): Customer
    {
        return Customer::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Reseller '.$tag,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag,
            'password' => Hash::make('secret-password'),
            'is_active' => true,
        ]);
    }

    protected function makeBuyer(Company $company): Customer
    {
        return Customer::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Buyer',
            'phone' => '018'.random_int(10000000, 99999999),
            'address' => 'Dhaka',
            'is_active' => true,
        ]);
    }

    protected function makeOrder(Company $company, Customer $reseller, Customer $buyer, string $number, string $status, float $total, $date): Order
    {
        app(CompanyContext::class)->set($company);

        $order = Order::query()->create([
            'company_id' => $company->getKey(),
            'order_number' => $number,
            'customer_id' => $buyer->getKey(),
            'reseller_customer_id' => $reseller->getKey(),
            'customer_name' => $buyer->name,
            'order_date' => $date,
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

        // These orders have no lines, and saving recalculates the totals from
        // the lines; put the wanted total back without firing that again.
        $order->forceFill(['subtotal' => $total, 'total_amount' => $total, 'due_amount' => $total])->saveQuietly();

        return $order;
    }
}
