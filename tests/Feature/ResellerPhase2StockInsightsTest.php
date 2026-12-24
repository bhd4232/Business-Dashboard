<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\StockInsights;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 stock insight: a reseller sees only products they picked, and
 * the sold-in-30-days rate counts only their own orders — another
 * reseller's pick and sales never appear.
 */
class ResellerPhase2StockInsightsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    public function test_only_own_picks_and_own_sales_are_shown(): void
    {
        $this->company = $this->makeCompany();
        app(CompanyContext::class)->set($this->company);
        $a = $this->makeReseller('a');
        $b = $this->makeReseller('b');
        $buyer = $this->makeBuyer();

        // 390 received, 330 sold below: 60 left.
        $mine = $this->pickProduct($a, 'Alpha Fan', 390);
        $theirs = $this->pickProduct($b, 'Secret Gadget', 60);

        // A sold 30 pieces, B sold 300 of A's product too: A's rate must
        // count only A's 30, so 60 stock at 1/day lasts about 60 days.
        $this->makeOrderWithItem($a, $buyer, $mine, 30);
        $this->makeOrderWithItem($b, $buyer, $mine, 300);
        $this->makeOrderWithItem($b, $buyer, $theirs, 10);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        Livewire::test(StockInsights::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs])
            ->assertSee('Alpha Fan')
            ->assertDontSee('Secret Gadget')
            ->assertSee('60 days');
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

    protected function pickProduct(Customer $reseller, string $name, int $stock): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => $name,
            'sku' => 'P2-'.Str::random(6),
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 200,
            'stock' => 0,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'tier_prices' => [],
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create([
            'product_id' => $product->getKey(),
            'type' => 'opening',
            'quantity' => $stock,
        ]);
        ResellerProduct::query()->create([
            'customer_id' => $reseller->getKey(),
            'product_id' => $product->getKey(),
            'is_active' => true,
        ]);

        return $product->fresh();
    }

    protected function makeOrderWithItem(Customer $reseller, Customer $buyer, Product $product, int $quantity): void
    {
        $order = Order::query()->create([
            'company_id' => $this->company->getKey(),
            'order_number' => 'P2-'.Str::random(8),
            'customer_id' => $buyer->getKey(),
            'reseller_customer_id' => $reseller->getKey(),
            'customer_name' => $buyer->name,
            'order_date' => now(),
            'subtotal' => 500 * $quantity,
            'discount' => 0,
            'vat' => 0,
            'shipping_fee' => 0,
            'total_amount' => 500 * $quantity,
            'paid_amount' => 0,
            'due_amount' => 500 * $quantity,
            'status' => Order::STATUS_COMPLETED,
            'source' => Order::SOURCE_STOREFRONT,
        ]);
        OrderItem::query()->create([
            'company_id' => $this->company->getKey(),
            'order_id' => $order->getKey(),
            'product_id' => $product->getKey(),
            'quantity' => $quantity,
            'unit_price' => 500,
            'subtotal' => 500 * $quantity,
        ]);
    }
}
