<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VouchersPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_vouchers_list_has_approved_kpis_tabs_and_phone_card(): void
    {
        $company = Company::query()->create([
            'name' => 'Voucher Co', 'slug' => 'voucher-co', 'invoice_prefix' => 'VCH',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        Voucher::query()->create([
            'company_id' => $company->getKey(), 'voucher_number' => 'VCH-PILOT-1',
            'type' => Voucher::TYPE_CREDIT, 'status' => Voucher::STATUS_PENDING,
            'transaction_type' => 'customer_payment', 'amount' => 1200, 'currency' => 'BDT',
            'submitted_by' => $user->getKey(), 'purpose' => 'Pilot',
        ]);

        $html = $this->get('/admin/finance/vouchers')->assertOk()->getContent();

        foreach (['Pending', 'Verified', 'Paid', 'This month'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        foreach (['All', 'Pending', 'Verified', 'Paid'] as $tab) {
            $this->assertStringContainsString($tab, $html);
        }

        $this->assertStringContainsString('zz-voucher-card', $html);
        $this->assertStringContainsString('VCH-PILOT-1', $html);
        $this->assertStringContainsString('zz-list-page', $html);
        $this->assertStringContainsString('zz-ft-widget', $html);
        $this->assertStringContainsString('Fund Transfers', $html);

        $this->get('/admin/finance/vouchers/create')->assertOk()->assertSee('zz-pf-card', false);
    }
}
