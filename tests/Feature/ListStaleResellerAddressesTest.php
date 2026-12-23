<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The report that finds open reseller orders the courier would get an old address for. */
class ListStaleResellerAddressesTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_only_open_reseller_orders_whose_typed_address_is_not_the_one_on_record(): void
    {
        $company = Company::query()->create(['name' => 'Addr Co', 'slug' => 'addr-co', 'invoice_prefix' => 'ADDR', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true])->fresh();
        app(CompanyContext::class)->set($company);
        $reseller = Customer::query()->create(['name' => 'Seller', 'phone' => '01911000001', 'reseller_status' => 'approved', 'is_active' => true]);
        $buyer = Customer::query()->create(['name' => 'Buyer', 'phone' => '01911000002', 'address' => 'Old house, Dhaka', 'is_active' => true]);
        $order = fn (string $number, string $address, array $extra = []): Order => Order::query()->create([
            'customer_id' => $buyer->getKey(), 'reseller_customer_id' => $reseller->getKey(), 'order_number' => $number, 'order_date' => now(),
            'status' => Order::STATUS_CONFIRMED, 'note' => "Reseller portal order\nDelivery address: {$address}\nCash on delivery", ...$extra,
        ]);
        $order('ADDR-STALE', 'New house, Sylhet');
        $order('ADDR-SAME', 'old  house, dhaka');
        $order('ADDR-DONE', 'New house, Sylhet', ['status' => Order::STATUS_CANCELLED]);
        $order('ADDR-OWN', 'New house, Sylhet', ['reseller_customer_id' => null]);
        app(CompanyContext::class)->clear();

        $this->assertSame(0, Artisan::call('reseller:check-addresses'));
        $output = Artisan::output();

        $this->assertStringContainsString('ADDR-STALE', $output);
        foreach (['ADDR-SAME', 'ADDR-DONE', 'ADDR-OWN'] as $other) {
            $this->assertStringNotContainsString($other, $output);
        }
        $this->assertSame('Old house, Dhaka', $buyer->fresh()->address);
    }
}
