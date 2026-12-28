<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerLevel;
use App\Models\ResellerPayoutRequest;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResellerListsBanglaTest extends TestCase
{
    use RefreshDatabase;

    private Customer $reseller;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Reseller Bangla Co', 'slug' => 'reseller-bangla-co', 'invoice_prefix' => 'RBC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        $level = ResellerLevel::query()->create(['company_id' => $company->getKey(), 'name' => 'Silver', 'sort_order' => 1, 'return_charge' => 80, 'min_withdrawal' => 500]);
        $this->reseller = new Customer(['name' => 'Rakib', 'phone' => '01712000001', 'reseller_status' => 'approved', 'reseller_slug' => 'rakib', 'business_name' => 'Rakib Store', 'is_active' => true, 'reseller_level_id' => $level->getKey()]);
        $this->reseller->company_id = $company->getKey();
        $this->reseller->forceFill(['password' => Hash::make('secret-password')])->save();

        ResellerDepositEntry::query()->create(['company_id' => $company->getKey(), 'customer_id' => $this->reseller->getKey(), 'type' => ResellerDepositEntry::TYPE_ADJUSTMENT, 'amount' => 1500, 'note' => 'Opening']);
        ResellerPayoutRequest::query()->create(['company_id' => $company->getKey(), 'customer_id' => $this->reseller->getKey(), 'amount' => 1250.5, 'method' => 'bkash', 'account_details' => '01712000001', 'status' => ResellerPayoutRequest::STATUS_REQUESTED]);

        app()->setLocale('bn');
    }

    public function test_the_money_cards_read_in_bangla_numbers(): void
    {
        $this->get('/admin/resellers/reseller-deposits')->assertOk()->assertSee('৳ ১,৫০০')->assertDontSee('৳ 1,500');
        $this->get('/admin/resellers/reseller-payout-requests')->assertOk()->assertSee('৳ ১,২৫০.৫')->assertDontSee('৳ 1,250.5');
        $this->get('/admin/resellers/reseller-levels')->assertOk()->assertSee('৳ ৮০')->assertSee('৳ ৫০০');
    }

    public function test_a_reseller_without_a_logo_gets_a_small_initial_not_an_empty_box(): void
    {
        $this->get('/admin/resellers/resellers/'.$this->reseller->getKey())
            ->assertOk()
            ->assertSee('zz-pd-media is-missing-image', false)
            ->assertSee('৳ ১,৫০০');
    }
}
