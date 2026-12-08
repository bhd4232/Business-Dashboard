<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\InvestorNominee;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\SupportThread;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Investor Portal phase 2 on the phone: I9 Support and I10 Profile / payment accounts / nominees. */
class MobileAppInvestorAccountTest extends TestCase
{
    use RefreshDatabase;

    private static int $prefix = 8300;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_investor_asks_a_question_reads_the_thread_and_replies(): void
    {
        $company = $this->company('Alpha', ims: true);
        $account = $this->account($company, '01711000301', 'Investor A');
        $project = $this->project($company, $account->investor, 'PA-1');
        $headers = $this->bearer($account);

        $list = $this->getJson('/api/v1/app/investor/support', $headers)->assertOk()->json();
        $this->assertSame([], $list['items']);
        $this->assertSame([(string) $company->id], array_column($list['companies'], 'key'));
        $this->assertSame(["{$company->id}:{$project->id}"], array_column($list['projects'], 'key'));

        $opened = $this->postJson('/api/v1/app/investor/support', ['subject' => 'Payout', 'body' => 'When is the profit paid?', 'project_id' => $project->id], $headers)
            ->assertOk()->json();
        $thread = SupportThread::query()->withoutGlobalScopes()->findOrFail($opened['id']);
        $this->assertSame($project->id, (int) $thread->project_id);

        $thread->forceFill(['investor_unread' => true])->save();
        $detail = $this->getJson("/api/v1/app/investor/support/{$company->id}/{$thread->id}", $headers)->assertOk()->json();
        $this->assertSame('When is the profit paid?', $detail['messages'][0]['body']);
        $this->assertFalse($thread->fresh()->investor_unread);

        $this->postJson("/api/v1/app/investor/support/{$company->id}/{$thread->id}/reply", ['body' => 'Thank you'], $headers)->assertOk();
        $this->assertSame(2, $thread->messages()->count());

        $this->postJson("/api/v1/app/investor/support/{$company->id}/{$thread->id}/reply", ['body' => '   '], $headers)->assertStatus(422);
    }

    public function test_another_investor_cannot_read_or_answer_the_thread(): void
    {
        $company = $this->company('Alpha', ims: true);
        $a = $this->account($company, '01711000311', 'Investor A');
        $b = $this->account($company, '01711000312', 'Investor B');
        $id = $this->postJson('/api/v1/app/investor/support', ['subject' => 'Q', 'body' => 'Hello'], $this->bearer($a))->assertOk()->json('id');

        $this->assertSame([], $this->getJson('/api/v1/app/investor/support', $this->bearer($b))->json('items'));
        $this->getJson("/api/v1/app/investor/support/{$company->id}/{$id}", $this->bearer($b))->assertNotFound();
        $this->postJson("/api/v1/app/investor/support/{$company->id}/{$id}/reply", ['body' => 'Hi'], $this->bearer($b))->assertNotFound();
    }

    public function test_without_ims_there_is_no_support(): void
    {
        $off = $this->company('Beta', ims: false);
        $c = $this->account($off, '01711000313', 'Investor C');
        $this->assertSame([], $this->getJson('/api/v1/app/investor/support', $this->bearer($c))->json('companies'));
        $this->postJson('/api/v1/app/investor/support', ['subject' => 'Q', 'body' => 'Hello'], $this->bearer($c))->assertNotFound();
    }

    public function test_details_show_own_nominees_and_payment_accounts_with_masked_numbers(): void
    {
        $company = $this->company('Alpha', ims: true);
        $account = $this->account($company, '01711000321', 'Investor A');
        $account->investor->forceFill(['nid_number' => '1234567890123', 'address' => 'Dhaka'])->save();
        InvestorNominee::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'investor_id' => $account->investor_id, 'name' => 'Nominee One', 'relation' => 'Son', 'share_percent' => 100]);
        $other = $this->account($company, '01711000322', 'Investor B');

        $headers = $this->bearer($account);
        $this->postJson('/api/v1/app/investor/account/payment-accounts', ['type' => 'mfs', 'mfs_provider' => 'bkash', 'mfs_number' => '01711000321'], $headers)->assertOk();
        $this->postJson('/api/v1/app/investor/account/payment-accounts', ['type' => 'bank', 'bank_name' => 'Bank', 'branch_name' => 'Main', 'routing_number' => '123', 'account_name' => 'A', 'account_number' => '999'], $headers)
            ->assertStatus(422);
        $this->postJson('/api/v1/app/investor/account/payment-accounts', ['type' => 'mfs', 'mfs_provider' => 'bkash', 'mfs_number' => '01800000000'], $this->bearer($other))->assertOk();

        $details = $this->getJson('/api/v1/app/investor/account', $headers)->assertOk()->json();
        $this->assertSame('Dhaka', $details['address']);
        $this->assertSame('••••0123', $details['investor_id_masked']);
        $this->assertStringNotContainsString('1234567890123', json_encode($details) ?: '');
        $this->assertSame(['Nominee One'], array_column($details['nominees'], 'name'));
        $this->assertCount(1, $details['payment_accounts']);
        $this->assertSame(InvestorBankAccount::STATUS_PENDING, $details['payment_accounts'][0]['status']);
        $this->assertStringContainsString('01711000321', $details['payment_accounts'][0]['display']);
    }

    public function test_payment_account_cannot_be_added_to_another_company(): void
    {
        $alpha = $this->company('Alpha', ims: true);
        $beta = $this->company('Beta', ims: true);
        $account = $this->account($alpha, '01711000331', 'Investor A');

        $this->postJson('/api/v1/app/investor/account/payment-accounts', ['company_id' => $beta->id, 'type' => 'mfs', 'mfs_provider' => 'bkash', 'mfs_number' => '01711000331'], $this->bearer($account))
            ->assertNotFound();
        $this->assertSame(0, InvestorBankAccount::query()->withoutGlobalScopes()->count());
    }

    public function test_routes_need_an_investor_token(): void
    {
        $this->getJson('/api/v1/app/investor/support')->assertUnauthorized();
        $this->getJson('/api/v1/app/investor/account')->assertUnauthorized();
        $this->postJson('/api/v1/app/investor/account/payment-accounts', [])->assertUnauthorized();
    }

    private function project(Company $company, Investor $investor, string $code): InvestmentProject
    {
        $project = InvestmentProject::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'project_code' => $code,
            'name' => 'Project '.$code,
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->subDays(30)->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'status' => 'running',
        ]);

        Investment::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'investor_id' => $investor->id,
            'amount' => 100000,
            'payment_method' => 'bank',
            'invested_at' => now()->subDays(25)->toDateString(),
            'status' => Investment::STATUS_ACTIVE,
        ]);

        return $project;
    }

    private function company(string $name, bool $ims): Company
    {
        $prefix = ++self::$prefix;
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'S'.$prefix,
            'currency' => 'BDT',
            'is_active' => true,
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'-'.$prefix.'.test',
            ...($ims ? ['ims_enabled' => true, 'ims_domain' => 'ims-'.strtolower($name).'-'.$prefix.'.test'] : []),
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function account(Company $company, string $phone, string $name): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone]);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => 'a-strong-password-1'])->save();

        return $account;
    }

    /** @return array<string, string> */
    private function bearer(InvestorPortalAccount $account): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($account, 'test phone')[1]];
    }
}
