<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerOrderPlacementService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** A company with the team program on (10%), an approved leader and one approved member. Prices are chosen so the company's price never looks like the member's. */
trait BuildsResellerTeam
{
    protected Company $company;

    protected Customer $leader;

    protected Customer $member;

    protected StorefrontPaymentMethod $bkash;

    protected function buildTeam(string $domain = 'team.example.test'): void
    {
        $this->company = Company::query()->create([
            'name' => 'Team Co '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(5)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
            'reseller_module_enabled' => true, 'reseller_subdomains_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false, 'reseller_cost_per_unit' => 0, 'reseller_return_charge' => 0,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
            'reseller_team_enabled' => true, 'reseller_team_rate' => 10,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->bkash = StorefrontPaymentMethod::query()->create([
            'company_id' => $this->company->getKey(), 'type' => StorefrontPaymentMethod::TYPE_MANUAL,
            'name' => 'bKash', 'account_number' => '01800000000', 'instructions' => 'Send money', 'is_active' => true,
        ]);
        $this->leader = $this->makeReseller('Leader Lima', '01711000001', ['team_leader_status' => Customer::LEADER_APPROVED, 'team_leader_approved_at' => now(), 'referral_code' => 'lima-shop']);
        $this->member = $this->makeReseller('Member Mitu', '01711000002', ['referred_by_customer_id' => $this->leader->getKey(), 'referred_at' => now(), 'referral_source' => 'link']);
    }

    protected function settings(array $values): void
    {
        StorefrontSetting::query()->where('company_id', $this->company->getKey())->sole()->update($values);
        $this->company->unsetRelation('storefrontSetting');
        $this->leader = $this->leader->fresh();
        $this->member = $this->member->fresh();
    }

    protected function makeReseller(string $name, string $phone, array $extra = []): Customer
    {
        $customer = (new Customer)->forceFill($extra + [
            'company_id' => $this->company->getKey(), 'name' => $name, 'phone' => $phone, 'reseller_status' => 'approved',
            'reseller_slug' => Str::slug($name), 'business_name' => $name.' Shop', 'is_active' => true, 'password' => Hash::make('secret-password'),
        ]);
        $customer->save();

        return $customer->fresh();
    }

    protected function product(string $name, ?float $wholesale, float $price = 1000, array $extra = [], ?array $resellers = null): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'TM-'.Str::random(6), 'price' => $price, 'sale_price' => $price,
            'cost_price' => 20, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE, 'reseller_wholesale_rate' => $wholesale, 'reseller_suggested_price' => $price,
        ] + $extra)->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 500]);

        foreach ($resellers ?? [$this->leader, $this->member] as $reseller) {
            ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);
        }

        return $product->fresh();
    }

    /** @param  'store'|'zero'|'own'  $method */
    protected function order(Customer $reseller, Product $product, int $quantity = 1, float $price = 1000, string $method = 'store', string $phone = '01877886233'): Order
    {
        $payment = ['payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => Str::random(8)];

        return app(ResellerOrderPlacementService::class)->place(
            $reseller,
            ['name' => 'Buyer', 'phone' => $phone, 'address' => 'Dhaka, Mirpur 10, Road 5', 'note' => null],
            [['product_id' => $product->getKey(), 'quantity' => $quantity, 'price' => $price]],
            $method === 'own' ? $payment + ['courier_name' => 'Pathao', 'parcel_id' => 'P-'.Str::random(8)] : null,
            $method === 'zero' ? $payment : null,
            separate: true,
        )->fresh();
    }

    protected function deliver(Order $order): Order
    {
        $order = $order->fresh();
        $order->update(['delivery_status' => CourierBooking::STATUS_DELIVERED, 'status' => Order::STATUS_COMPLETED]);

        return $order->fresh();
    }

    protected function topUp(Customer $reseller, float $amount): void
    {
        ResellerDepositEntry::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $reseller->getKey(),
            'type' => ResellerDepositEntry::TYPE_ADJUSTMENT, 'amount' => $amount, 'note' => 'Top up',
        ]);
    }

    protected function asPortal(Customer $reseller): void
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($reseller->fresh(), 'customer');
    }
}
