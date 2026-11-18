<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoucherViewDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_voucher_view_uses_the_identity_cards_approval_trail_and_attachments_card(): void
    {
        $company = Company::query()->create([
            'name' => 'Voucher View Co', 'slug' => 'voucher-view-co', 'invoice_prefix' => 'VVC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        $account = Account::query()->create(['name' => 'City Bank', 'type' => 'bank', 'opening_balance' => 100000]);
        $customer = Customer::query()->create(['name' => 'Rahim Uddin', 'phone' => '01711112222']);

        $voucher = Voucher::query()->create([
            'company_id' => $company->getKey(),
            'voucher_number' => 'CV-VIEW-001',
            'type' => Voucher::TYPE_CREDIT,
            'status' => Voucher::STATUS_VERIFIED,
            'transaction_type' => 'customer_payment',
            'amount' => 12500,
            'currency' => 'BDT',
            'customer_id' => $customer->getKey(),
            'account_id' => $account->getKey(),
            'confirmation_source' => 'whatsapp',
            'transaction_id' => 'bKash TRX 8F2A19',
            'purpose' => 'Customer payment for invoice CUST-TEST-001.',
            'submitted_by' => $user->getKey(),
            'verified_by' => $user->getKey(),
            'verified_at' => now(),
        ]);

        $html = $this->get('/admin/finance/vouchers/'.$voucher->getKey())
            ->assertOk()
            ->assertSee('CV-VIEW-001')
            ->assertSee('Credit Voucher')
            ->assertSee('Verified')
            ->assertSee('City Bank')
            ->assertSee('Rahim Uddin')
            ->assertSee('bKash TRX 8F2A19')
            ->assertSee('Customer payment for invoice CUST-TEST-001.')
            ->assertSee('Voucher details')
            ->assertSee('Approval trail')
            ->assertSee('Not approved yet')
            ->assertSee('No attachments.')
            ->getContent();

        $this->assertStringContainsString('zz-vd-head', $html);
        $this->assertStringContainsString('zz-vd-facts', $html);
        $this->assertStringContainsString('zz-vd-grid', $html);
        $this->assertStringContainsString('zz-vd-trail', $html);
        $this->assertStringContainsString('zz-vd-card', $html);
    }

    public function test_voucher_view_renders_a_pending_voucher_without_optional_data(): void
    {
        $company = Company::query()->create([
            'name' => 'Pending Voucher Co', 'slug' => 'pending-voucher-co', 'invoice_prefix' => 'PVC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->getKey()]);

        $voucher = Voucher::query()->create([
            'company_id' => $company->getKey(),
            'voucher_number' => 'CV-PENDING-001',
            'type' => Voucher::TYPE_CREDIT,
            'status' => Voucher::STATUS_PENDING,
            'transaction_type' => 'other',
            'amount' => 500,
            'currency' => 'BDT',
            'submitted_by' => $user->getKey(),
        ]);

        $this->get('/admin/finance/vouchers/'.$voucher->getKey())
            ->assertOk()
            ->assertSee('CV-PENDING-001')
            ->assertSee('Pending')
            ->assertSee('No notes.')
            ->assertSee('Not verified yet')
            ->assertSee('Not approved yet');
    }
}
