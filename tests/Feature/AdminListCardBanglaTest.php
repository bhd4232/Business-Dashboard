<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerRiskProfile;
use App\Models\Product;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminListCardBanglaTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Bangla Card Co', 'slug' => 'bangla-card-co', 'invoice_prefix' => 'BNC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
    }

    private function signInBangla(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession([
                'current_company_id' => $this->company->getKey(),
                'admin_locale' => 'bn',
            ]);
    }

    public function test_product_phone_card_status_is_bangla(): void
    {
        $this->signInBangla();

        Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'বাংলা কার্ড পণ্য', 'sku' => 'BNC-1',
            'price' => 100, 'sale_price' => 100, 'stock' => 4,
            'unit' => 'pcs', 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);

        $html = $this->get('/admin/inventory/products')->assertOk()->getContent();

        $this->assertStringContainsString('zz-product-card-status', $html);
        $this->assertStringContainsString('পাওয়া যাচ্ছে', $html);
    }

    public function test_voucher_phone_card_status_type_and_transaction_are_bangla(): void
    {
        $this->signInBangla();
        $user = User::query()->firstOrFail();

        Voucher::query()->create([
            'company_id' => $this->company->getKey(), 'voucher_number' => 'BNC-VCH-1',
            'type' => Voucher::TYPE_CREDIT, 'status' => Voucher::STATUS_APPROVED,
            'transaction_type' => 'customer_payment', 'amount' => 1200, 'currency' => 'BDT',
            'submitted_by' => $user->getKey(), 'purpose' => 'Pilot',
        ]);

        $html = $this->get('/admin/finance/vouchers')->assertOk()->getContent();

        $this->assertStringContainsString('zz-voucher-card', $html);
        $this->assertStringContainsString('অনুমোদিত', $html);
        $this->assertStringContainsString('ক্রেডিট ভাউচার', $html);
        $this->assertStringContainsString('গ্রাহক পেমেন্ট', $html);
    }

    public function test_customer_phone_card_risk_level_is_bangla(): void
    {
        $this->signInBangla();

        $customer = Customer::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'বাংলা কার্ড গ্রাহক', 'phone' => '01700000000',
            'opening_balance' => 0, 'is_active' => true,
        ]);

        CustomerRiskProfile::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $customer->getKey(),
            'phone' => $customer->phone, 'risk_level' => CustomerRiskProfile::LEVEL_HIGH, 'risk_score' => 90,
        ]);

        $html = $this->get('/admin/sales/customers')->assertOk()->getContent();

        $this->assertStringContainsString('zz-customer-card-risk', $html);
        $this->assertStringContainsString('উচ্চ ঝুঁকি', $html);
    }
}
