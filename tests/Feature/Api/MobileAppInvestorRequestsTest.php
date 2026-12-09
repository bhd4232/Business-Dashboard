<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\InvestorRequest;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Investor Portal phase 2 on the phone: I12 My businesses and I7 Requests. */
class MobileAppInvestorRequestsTest extends TestCase
{
    use RefreshDatabase;

    private static int $prefix = 8100;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_businesses_show_only_the_persons_own_company_figures(): void
    {
        $company = $this->company('Alpha');
        $account = $this->account($company, '01711000201', 'Investor A');
        $this->project($company, $account->investor, 'PA-1', 100000);
        $other = $this->account($company, '01711000202', 'Investor B');
        $this->project($company, $other->investor, 'PB-1', 900000);

        $items = $this->getJson('/api/v1/app/investor/businesses', $this->bearer($account))->assertOk()->json('items');

        $this->assertCount(1, $items);
        $this->assertSame($company->id, $items[0]['company_id']);
        $this->assertTrue($items[0]['current']);
        $this->assertSame('BDT', $items[0]['currency']);
        $this->assertIsString($items[0]['total_invested']);
        $this->assertSame('100000.00', $items[0]['total_invested']);
    }

    public function test_investor_sends_a_withdrawal_notice_sees_it_and_cancels_it(): void
    {
        $company = $this->company('Alpha');
        $account = $this->account($company, '01711000211', 'Investor A');
        $project = $this->project($company, $account->investor, 'PA-1', 100000);
        $headers = $this->bearer($account);

        $options = $this->getJson('/api/v1/app/investor/requests/options', $headers)->assertOk()->json();
        $this->assertContains(InvestorRequest::TYPE_WITHDRAWAL, array_column($options['types'], 'key'));
        $this->assertNotContains(InvestorRequest::TYPE_EMERGENCY, array_column($options['types'], 'key'));
        $target = "{$company->id}:p{$project->id}";
        $this->assertContains($target, array_column($options['withdrawal_targets'], 'key'));

        $this->postJson('/api/v1/app/investor/requests', ['type' => InvestorRequest::TYPE_WITHDRAWAL, 'target' => $target, 'message' => 'Please'], $headers)
            ->assertOk()->assertJsonPath('ok', true);

        $items = $this->getJson('/api/v1/app/investor/requests', $headers)->assertOk()->json('items');
        $this->assertCount(1, $items);
        $this->assertSame(InvestorRequest::TYPE_WITHDRAWAL, $items[0]['type']);
        $this->assertSame('pending', $items[0]['status']);
        $this->assertTrue($items[0]['can_cancel']);

        // A second pending one of the same kind is refused by InvestorRequestService.
        $this->postJson('/api/v1/app/investor/requests', ['type' => InvestorRequest::TYPE_WITHDRAWAL, 'target' => $target], $headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused');

        $this->postJson("/api/v1/app/investor/requests/{$company->id}/{$items[0]['id']}/cancel", [], $headers)->assertOk();
        $this->assertSame(InvestorRequest::STATUS_CANCELLED, InvestorRequest::query()->withoutGlobalScopes()->find($items[0]['id'])->status);
    }

    public function test_another_investor_cannot_see_or_cancel_the_request(): void
    {
        $company = $this->company('Alpha');
        $a = $this->account($company, '01711000221', 'Investor A');
        $b = $this->account($company, '01711000222', 'Investor B');
        $project = $this->project($company, $a->investor, 'PA-1', 100000);

        $this->postJson('/api/v1/app/investor/requests', ['type' => InvestorRequest::TYPE_WITHDRAWAL, 'target' => "{$company->id}:p{$project->id}"], $this->bearer($a))->assertOk();
        $id = InvestorRequest::query()->withoutGlobalScopes()->value('id');

        $this->assertSame([], $this->getJson('/api/v1/app/investor/requests', $this->bearer($b))->assertOk()->json('items'));
        $this->postJson("/api/v1/app/investor/requests/{$company->id}/{$id}/cancel", [], $this->bearer($b))->assertNotFound();
        $this->assertSame(InvestorRequest::STATUS_PENDING, InvestorRequest::query()->withoutGlobalScopes()->find($id)->status);

        // B cannot point a withdrawal at A's project either.
        $this->postJson('/api/v1/app/investor/requests', ['type' => InvestorRequest::TYPE_WITHDRAWAL, 'target' => "{$company->id}:p{$project->id}"], $this->bearer($b))
            ->assertStatus(422);
    }

    public function test_choices_from_another_company_and_unknown_kinds_are_refused(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');
        $account = $this->account($alpha, '01711000231', 'Investor A');
        $project = $this->project($alpha, $account->investor, 'PA-1', 100000);
        $headers = $this->bearer($account);

        $this->postJson('/api/v1/app/investor/requests', ['type' => InvestorRequest::TYPE_WITHDRAWAL, 'target' => "{$beta->id}:p{$project->id}"], $headers)->assertNotFound();
        $this->postJson('/api/v1/app/investor/requests', ['type' => InvestorRequest::TYPE_EMERGENCY, 'target' => "{$alpha->id}:p{$project->id}"], $headers)->assertStatus(422);
        $this->postJson('/api/v1/app/investor/requests', ['type' => 'anything'], $headers)->assertStatus(422);
        $this->assertSame(0, InvestorRequest::query()->withoutGlobalScopes()->count());
    }

    public function test_office_token_cannot_use_investor_request_routes(): void
    {
        $this->getJson('/api/v1/app/investor/requests')->assertUnauthorized();
        $this->getJson('/api/v1/app/investor/businesses')->assertUnauthorized();
        $this->postJson('/api/v1/app/investor/requests', ['type' => 'withdrawal'])->assertUnauthorized();
    }

    private function project(Company $company, Investor $investor, string $code, int $amount): InvestmentProject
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
            'amount' => $amount,
            'payment_method' => 'bank',
            'invested_at' => now()->subDays(25)->toDateString(),
            'status' => Investment::STATUS_ACTIVE,
        ]);

        return $project;
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'R'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'-'.self::$prefix.'.test',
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
