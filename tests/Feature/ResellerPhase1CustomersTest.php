<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Customers;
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
 * Phase 1 customer list: a reseller sees only buyers who ordered through
 * them; another reseller's buyer (same company) never appears.
 */
class ResellerPhase1CustomersTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_own_customers_are_listed(): void
    {
        $company = $this->makeCompany();
        $a = $this->makeReseller($company, 'a');
        $b = $this->makeReseller($company, 'b');
        $buyerA = $this->makeBuyer($company);
        $buyerA->update(['name' => 'Buyer Alpha']);
        $buyerB = $this->makeBuyer($company);
        $buyerB->update(['name' => 'Buyer Secret']);

        $this->makeOrder($company, $a, $buyerA, 'A-CUST-1', Order::STATUS_COMPLETED, 500, now());
        $this->makeOrder($company, $a, $buyerA, 'A-CUST-2', Order::STATUS_RETURNED, 300, now());
        $this->makeOrder($company, $b, $buyerB, 'B-CUST-1', Order::STATUS_COMPLETED, 5000, now());
        // Same buyer also bought through B: A's counts must not include it.
        $this->makeOrder($company, $b, $buyerA, 'B-CUST-2', Order::STATUS_COMPLETED, 9000, now());

        app(CompanyContext::class)->set($company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        Livewire::test(Customers::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$buyerA])
            ->assertCanNotSeeTableRecords([$buyerB])
            ->assertSee('Buyer Alpha')
            ->assertDontSee('Buyer Secret');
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
