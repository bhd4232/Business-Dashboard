<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Reviews;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 1 reviews: attributed by order (reseller_customer_id), never by
 * product, so another reseller's review of the same product stays hidden.
 */
class ResellerPhase1ReviewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_reviews_of_own_orders_are_listed(): void
    {
        $company = $this->makeCompany();
        $a = $this->makeReseller($company, 'a');
        $b = $this->makeReseller($company, 'b');
        $buyer = $this->makeBuyer($company);

        app(CompanyContext::class)->set($company);

        $product = Product::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Reviewed Product',
            'sku' => 'REV-'.Str::random(6),
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 300,
            'stock' => 10,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        $orderA = $this->makeOrder($company, $a, $buyer, 'A-REV-1', Order::STATUS_COMPLETED, 500, now());
        $orderB = $this->makeOrder($company, $b, $buyer, 'B-REV-1', Order::STATUS_COMPLETED, 500, now());

        $mine = ProductReview::query()->create([
            'company_id' => $company->getKey(),
            'product_id' => $product->getKey(),
            'order_id' => $orderA->getKey(),
            'customer_id' => $buyer->getKey(),
            'customer_name' => 'Buyer',
            'rating' => 5,
            'comment' => 'My store review',
            'status' => ProductReview::STATUS_PENDING,
        ]);
        $theirs = ProductReview::query()->create([
            'company_id' => $company->getKey(),
            'product_id' => $product->getKey(),
            'order_id' => $orderB->getKey(),
            'customer_id' => $buyer->getKey(),
            'customer_name' => 'Buyer',
            'rating' => 1,
            'comment' => 'Other store secret review',
            'status' => ProductReview::STATUS_APPROVED,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        Livewire::test(Reviews::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs])
            ->assertSee('My store review')
            ->assertDontSee('Other store secret review');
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
