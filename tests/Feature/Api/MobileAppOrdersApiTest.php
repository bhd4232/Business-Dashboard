<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileAppOrdersApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_sales_staff_lists_orders_views_detail_transitions_stage_and_records_payment(): void
    {
        $company = $this->company('ZamZam');
        $staff = $this->staffOf($company, 'sales_staff');
        $token = $this->tokenFor($staff);

        [$customer, $order] = $this->makeOrder($company, 'Rahim', '01711000111', 2, 1500);

        // List with counts + search
        $this->getJson('/api/v1/app/office/orders', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('counts.all', 1)
            ->assertJsonPath('counts.confirmed', 1)
            ->assertJsonPath('items.0.id', $order->id)
            ->assertJsonPath('items.0.customer_name', 'Rahim')
            ->assertJsonPath('items.0.total_amount', '3000.00');

        $this->getJson('/api/v1/app/office/orders?q=01711000111', $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items');

        // Detail with items and allowed stages
        $detail = $this->getJson("/api/v1/app/office/orders/{$company->id}/{$order->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('order_number', $order->order_number)
            ->assertJsonPath('can_update', true)
            ->assertJsonPath('due_amount', '3000.00')
            ->assertJsonCount(1, 'items');
        $this->assertNotEmpty($detail->json('allowed_stages'));

        // Stage transition: confirmed -> processing
        $this->postJson("/api/v1/app/office/orders/{$company->id}/{$order->id}/stage", ['stage' => 'processing'], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('stage', 'processing');

        // Overpayment refused
        $this->postJson("/api/v1/app/office/orders/{$company->id}/{$order->id}/payment", [
            'amount' => 5000,
            'method' => 'cash',
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');

        // Partial payment updates paid/due
        $this->postJson("/api/v1/app/office/orders/{$company->id}/{$order->id}/payment", [
            'amount' => 1000,
            'method' => 'cash',
            'note' => 'Advance',
        ], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('paid_amount', '1000.00')
            ->assertJsonPath('due_amount', '2000.00')
            ->assertJsonCount(1, 'payments');

        // Cancel without reason refused; with reason succeeds
        $this->postJson("/api/v1/app/office/orders/{$company->id}/{$order->id}/stage", ['stage' => 'cancelled'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/orders/{$company->id}/{$order->id}/stage", [
            'stage' => 'cancelled',
            'reason' => 'Customer changed mind',
        ], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('stage', 'cancelled');

        // Customer list & detail
        $this->getJson('/api/v1/app/office/customers?q=Rahim', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $customer->id);

        $this->getJson("/api/v1/app/office/customers/{$company->id}/{$customer->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('name', 'Rahim')
            ->assertJsonCount(1, 'recent_orders');
    }

    public function test_company_isolation_and_permissions_are_enforced(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');
        [, $betaOrder] = $this->makeOrder($beta, 'Karim', '01722000222', 1, 500);

        $alphaSales = $this->staffOf($alpha, 'sales_staff');
        $alphaToken = $this->tokenFor($alphaSales);

        $this->getJson('/api/v1/app/office/orders', $this->bearer($alphaToken))
            ->assertOk()->assertJsonCount(0, 'items');
        $this->getJson("/api/v1/app/office/orders/{$beta->id}/{$betaOrder->id}", $this->bearer($alphaToken))
            ->assertStatus(404);

        // inventory_staff has no sales.view
        $invStaff = $this->staffOf($beta, 'inventory_staff');
        $invToken = $this->tokenFor($invStaff);
        $this->getJson('/api/v1/app/office/orders', $this->bearer($invToken))->assertStatus(403);
        $this->getJson('/api/v1/app/office/customers', $this->bearer($invToken))->assertStatus(403);

        // accountant has sales.view (or if not, 403) and no sales.update
        $accountant = $this->staffOf($beta, 'accountant');
        $accToken = $this->tokenFor($accountant);
        $this->postJson("/api/v1/app/office/orders/{$beta->id}/{$betaOrder->id}/stage", ['stage' => 'processing'], $this->bearer($accToken))
            ->assertStatus(403);
        $this->postJson("/api/v1/app/office/orders/{$beta->id}/{$betaOrder->id}/payment", ['amount' => 100, 'method' => 'cash'], $this->bearer($accToken))
            ->assertStatus(403);

        // Investor cannot open office orders
        $beta->forceFill(['ims_domain' => 'inv.example.test'])->save();
        StorefrontSetting::query()->create(['company_id' => $beta->id, 'site_type' => StorefrontSetting::SITE_BLADE, 'ims_portal_enabled' => true]);
        $account = app(CompanyContext::class)->within($beta, function () use ($beta): InvestorPortalAccount {
            $investor = Investor::query()->create([
                'company_id' => $beta->id,
                'name' => 'Inv',
                'phone' => '01799000999',
            ]);

            return InvestorPortalAccount::query()->create([
                'company_id' => $beta->id,
                'investor_id' => $investor->id,
                'name' => 'Inv',
                'phone' => '01799000999',
                'password' => 'strong-pass-123',
                'status' => InvestorPortalAccount::STATUS_ACTIVE,
            ]);
        });
        $invPortalToken = $this->tokenFor($account);
        $this->assertContains(
            $this->getJson('/api/v1/app/office/orders', $this->bearer($invPortalToken))->status(),
            [401, 403],
        );
    }

    private function company(string $name): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower($name).'-'.uniqid(),
            'currency' => 'BDT',
            'is_active' => true,
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    private function tokenFor(User|InvestorPortalAccount $owner): string
    {
        [, $plain] = MobileAppToken::issue($owner, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    /** @return array{0: Customer, 1: Order} */
    private function makeOrder(Company $company, string $name, string $phone, int $qty, float $unitPrice): array
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $name, $phone, $qty, $unitPrice): array {
            $customer = Customer::query()->create([
                'company_id' => $company->id,
                'name' => $name,
                'phone' => $phone,
                'address' => 'Dhaka',
                'is_active' => true,
            ]);

            $product = Product::query()->create([
                'company_id' => $company->id,
                'name' => 'Solar Fan',
                'sku' => 'SF-'.uniqid(),
                'cost_price' => 800,
                'price' => $unitPrice,
                'sale_price' => $unitPrice,
                'stock' => 0,
                'unit' => 'pcs',
                'reorder_level' => 1,
                'vat_rate' => 0,
                'status' => Product::STATUS_AVAILABLE,
                'is_active' => true,
            ]);
            $product->setStockFromProductForm(50);

            $order = Order::query()->create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'status' => Order::STATUS_CONFIRMED,
                'delivery_method' => Order::DELIVERY_COURIER,
                'order_date' => now()->toDateString(),
            ]);

            OrderItem::query()->create([
                'company_id' => $company->id,
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'unit_cost' => 800,
            ]);

            return [$customer->fresh(), $order->fresh()];
        });
    }
}
