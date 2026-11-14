<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerRiskProfile;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomersPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_list_has_approved_kpis_tabs_and_phone_card(): void
    {
        $company = Company::query()->create([
            'name' => 'Customer Co', 'slug' => 'customer-co', 'invoice_prefix' => 'CUS',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);

        $customer = Customer::query()->create([
            'name' => 'Pilot Buyer', 'phone' => '01700000000', 'address' => 'Dhaka',
            'customer_type' => 'retail', 'customer_source' => 'facebook',
            'opening_balance' => 0, 'is_active' => true,
        ]);

        CustomerRiskProfile::query()->create([
            'company_id' => $company->getKey(), 'customer_id' => $customer->getKey(),
            'phone' => $customer->phone, 'risk_level' => CustomerRiskProfile::LEVEL_HIGH, 'risk_score' => 90,
        ]);

        $html = $this->get('/admin/sales/customers')->assertOk()->getContent();

        foreach (['Total customers', 'With due', 'High risk', 'New this month'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        foreach (['All', 'Active', 'Inactive', 'With due'] as $tab) {
            $this->assertStringContainsString($tab, $html);
        }

        $this->assertStringContainsString('zz-customer-card', $html);
        $this->assertStringContainsString('Pilot Buyer', $html);
        $this->assertStringContainsString('zz-list-page', $html);

        $this->get('/admin/sales/customers/'.$customer->getKey())->assertOk();
        $this->get('/admin/sales/customers/'.$customer->getKey().'/edit')
            ->assertOk()
            ->assertSee('zz-pf-card', false);
    }
}
