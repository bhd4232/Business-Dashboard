<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierReturn;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileAppReportsCourierApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_manager_reads_sales_report_per_company_and_sales_staff_is_forbidden(): void
    {
        $company = $this->company('ZamZam');
        $manager = $this->staffOf($company, 'manager');
        $sales = $this->staffOf($company, 'sales_staff');

        app(CompanyContext::class)->within($company, function () use ($company): void {
            $customer = Customer::query()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01711000111', 'is_active' => true]);
            $product = Product::query()->create([
                'company_id' => $company->id, 'name' => 'Solar Fan', 'sku' => 'SF-R1',
                'cost_price' => 500, 'price' => 1500, 'sale_price' => 1500, 'stock' => 0,
                'unit' => 'pcs', 'reorder_level' => 5, 'vat_rate' => 0, 'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]);
            $product->setStockFromProductForm(20);
            $order = Order::query()->create([
                'company_id' => $company->id, 'customer_id' => $customer->id, 'customer_name' => 'Rahim',
                'status' => Order::STATUS_CONFIRMED, 'order_date' => now()->toDateString(),
            ]);
            OrderItem::query()->create([
                'company_id' => $company->id, 'order_id' => $order->id, 'product_id' => $product->id,
                'quantity' => 2, 'unit_price' => 1500, 'unit_cost' => 500,
            ]);
        });

        $this->getJson('/api/v1/app/office/reports/sales?period=month', $this->bearer($this->tokenFor($manager)))
            ->assertOk()
            ->assertJsonPath('period', 'month')
            ->assertJsonPath('companies.0.period_sales', '3000.00')
            ->assertJsonPath('companies.0.period_orders', 1)
            ->assertJsonPath('companies.0.top_products.0.name', 'Solar Fan');

        // Custom role without reports.view / finance.dashboard gets 403
        UserRole::query()->create(['name' => 'Basic Staff', 'slug' => 'basic_staff', 'permissions' => ['dashboard.view'], 'is_active' => true]);
        $basic = $this->staffOf($company, 'basic_staff');
        $this->getJson('/api/v1/app/office/reports/sales', $this->bearer($this->tokenFor($basic)))
            ->assertStatus(403);
    }

    public function test_sales_staff_lists_courier_bookings_runs_fraud_check_and_completes_return(): void
    {
        $company = $this->company('ZamZam');
        $sales = $this->staffOf($company, 'sales_staff');
        $token = $this->tokenFor($sales);

        [$booking, $return] = app(CompanyContext::class)->within($company, function () use ($company): array {
            $customer = Customer::query()->create(['company_id' => $company->id, 'name' => 'Karim', 'phone' => '01722000222', 'is_active' => true]);
            $provider = CourierProvider::query()->create([
                'company_id' => $company->id, 'name' => 'Manual', 'slug' => 'manual',
                'driver' => CourierProvider::DRIVER_MANUAL, 'credentials' => [], 'settings' => [], 'is_active' => true,
            ]);
            $order = Order::query()->create([
                'company_id' => $company->id, 'customer_id' => $customer->id, 'customer_name' => 'Karim',
                'status' => Order::STATUS_COMPLETED, 'order_date' => now()->toDateString(),
            ]);
            $b = CourierBooking::query()->create([
                'company_id' => $company->id, 'courier_provider_id' => $provider->id, 'order_id' => $order->id,
                'tracking_id' => 'TRK-7788', 'recipient_name' => 'Karim', 'recipient_phone' => '01722000222',
                'cod_amount' => 1200, 'status' => CourierBooking::STATUS_IN_TRANSIT,
            ]);
            $r = CourierReturn::query()->create([
                'company_id' => $company->id, 'courier_provider_id' => $provider->id, 'courier_booking_id' => $b->id,
                'reason' => 'Customer unreachable', 'status' => CourierReturn::STATUS_REQUESTED,
            ]);

            return [$b, $r];
        });

        $this->getJson('/api/v1/app/office/courier/bookings?q=TRK-7788', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $booking->id)
            ->assertJsonPath('items.0.tracking_id', 'TRK-7788');

        // Fraud check (local history + external)
        $this->getJson('/api/v1/app/office/courier/fraud-check?phone=01722000222', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('phone', '01722000222')
            ->assertJsonPath('local_orders.completed', 1);

        // Returns list & complete
        $this->getJson('/api/v1/app/office/courier/returns', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $return->id)
            ->assertJsonPath('items.0.can_complete', true);

        $this->postJson("/api/v1/app/office/courier/{$company->id}/returns/{$return->id}/complete", [], $this->bearer($token))
            ->assertOk();

        // Completing twice refused
        $this->postJson("/api/v1/app/office/courier/{$company->id}/returns/{$return->id}/complete", [], $this->bearer($token))
            ->assertStatus(422);

        // inventory_staff has no sales.view
        $inv = $this->staffOf($company, 'inventory_staff');
        $this->getJson('/api/v1/app/office/courier/bookings', $this->bearer($this->tokenFor($inv)))->assertStatus(403);
    }

    private function company(string $name): Company
    {
        return Company::query()->create(['name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'currency' => 'BDT', 'is_active' => true]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
