<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Orders;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 1 CSV export: only the reseller's own orders leave in the file,
 * and no cost/base-price column is present.
 */
class ResellerPhase1CsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_contains_only_own_orders_without_cost_columns(): void
    {
        $company = $this->makeCompany();
        $a = $this->makeReseller($company, 'a');
        $b = $this->makeReseller($company, 'b');
        $buyer = $this->makeBuyer($company);

        $this->makeOrder($company, $a, $buyer, 'A-CSV-1', Order::STATUS_CONFIRMED, 500, now());
        $this->makeOrder($company, $b, $buyer, 'B-CSV-SECRET', Order::STATUS_CONFIRMED, 5000, now());

        app(CompanyContext::class)->set($company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        $response = Livewire::test(Orders::class)->instance()->exportCsv();
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('A-CSV-1', $csv);
        $this->assertStringNotContainsString('B-CSV-SECRET', $csv);
        $this->assertStringNotContainsString('unit_cost', $csv);
        $this->assertStringNotContainsString('reseller_base_price', $csv);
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

        return Order::query()->create([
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
    }
}
