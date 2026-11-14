<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\StorefrontPayment;
use App\Services\CompanyContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Audit SEC-02 step 2: one gateway invoice, one payment. */
class StorefrontPaymentInvoiceIndexTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX = 'storefront_payments_company_gateway_invoice_unique';

    private function insertPayment(int $companyId, int $orderId, ?string $invoice, string $gateway = 'zinipay'): void
    {
        DB::table('storefront_payments')->insert([
            'company_id' => $companyId, 'order_id' => $orderId, 'gateway' => $gateway,
            'invoice_id' => $invoice, 'amount' => 500, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function orderId(Company $company): int
    {
        app(CompanyContext::class)->set($company);
        $customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01711'.random_int(100000, 999999), 'customer_type' => 'regular', 'opening_balance' => 0, 'is_active' => true]);

        return (int) Order::query()->create([
            'customer_id' => $customer->getKey(), 'customer_name' => 'Rahim',
            'order_date' => now()->toDateString(), 'status' => Order::STATUS_DRAFT,
        ])->getKey();
    }

    public function test_the_same_invoice_cannot_belong_to_two_payments_of_one_gateway(): void
    {
        $company = Company::defaultCompany() ?? Company::factory()->create();
        $order = $this->orderId($company);

        $this->insertPayment($company->getKey(), $order, 'INV-1');
        $this->insertPayment($company->getKey(), $order, null);
        $this->insertPayment($company->getKey(), $order, null);
        $this->insertPayment($company->getKey(), $order, 'INV-1', 'paystation');

        $this->expectException(QueryException::class);
        $this->insertPayment($company->getKey(), $order, 'INV-1');
    }

    public function test_the_migration_skips_the_index_instead_of_failing_when_a_duplicate_exists(): void
    {
        $company = Company::defaultCompany() ?? Company::factory()->create();
        $order = $this->orderId($company);

        Schema::table('storefront_payments', fn ($table) => $table->dropUnique(self::INDEX));
        $this->insertPayment($company->getKey(), $order, 'INV-9');
        $this->insertPayment($company->getKey(), $order, 'INV-9');

        $migration = require database_path('migrations/2026_11_17_100000_add_unique_invoice_to_storefront_payments.php');
        $migration->up();

        $this->assertFalse(Schema::hasIndex('storefront_payments', self::INDEX));

        DB::table('storefront_payments')->where('invoice_id', 'INV-9')->limit(1)->delete();
        $migration->up();

        $this->assertTrue(Schema::hasIndex('storefront_payments', self::INDEX));
    }
}
