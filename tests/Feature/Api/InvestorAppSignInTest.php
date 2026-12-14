<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\StorefrontSetting;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Investor sign-in in the IMS app with the login protection ON, as on the live
 * server (the other app tests switch LoginGate off). Owner report 2026-12-14:
 * the web sign-in failed once and worked the second time; the app never
 * signed in unless the web had just signed in.
 */
class InvestorAppSignInTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '01711000444';

    private const PASSWORD = 'a-strong-password-1';

    private const APP_HEADERS = ['User-Agent' => 'okhttp/4.12.0', 'Accept-Language' => 'bn', 'Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => true]);
    }

    public function test_an_investor_of_a_business_on_the_group_ims_domain_signs_in_at_the_first_try(): void
    {
        $this->groupImsCompany();
        $company = $this->company('Beta');
        $account = $this->activeAccount($company);

        $this->appLogin(self::PHONE)->assertOk()->assertJsonPath('user.id', $account->id);
    }

    public function test_the_app_signs_in_again_and_again(): void
    {
        $this->groupImsCompany();
        $account = $this->activeAccount($this->company('Beta'));

        foreach (range(1, 4) as $try) {
            $this->appLogin(self::PHONE)->assertOk()->assertJsonPath('user.id', $account->id);
        }
    }

    public function test_the_app_signs_in_with_the_username(): void
    {
        $this->groupImsCompany();
        $account = $this->activeAccount($this->company('Beta'));
        $account->forceFill(['username' => 'rahim.invest'])->save();

        $this->appLogin('Rahim.Invest')->assertOk()->assertJsonPath('user.id', $account->id);
    }

    public function test_the_app_signs_in_when_the_same_phone_has_an_older_account_elsewhere(): void
    {
        $this->groupImsCompany();
        $old = $this->company('Alpha');
        $this->activeAccount($old, 'another-old-password-9');
        $account = $this->activeAccount($this->company('Beta'));

        $this->appLogin(self::PHONE)->assertOk()->assertJsonPath('user.id', $account->id);
    }

    public function test_after_signing_in_the_app_opens_the_investor_home(): void
    {
        $this->groupImsCompany();
        $this->activeAccount($this->company('Beta'));

        $token = $this->appLogin(self::PHONE)->assertOk()->json('token');

        $this->withHeaders(self::APP_HEADERS + ['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/app/me')->assertOk();
        $this->withHeaders(self::APP_HEADERS + ['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/app/investor/home')->assertOk();
    }

    private function appLogin(string $login): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(self::APP_HEADERS)
            ->postJson('/api/v1/app/auth/login', ['login' => $login, 'password' => self::PASSWORD, 'device_name' => 'Nokia G10']);
    }

    /** The company that owns the one IMS domain every business uses (the live set-up). */
    private function groupImsCompany(): Company
    {
        return $this->company('Group', ['ims_enabled' => true, 'ims_domain' => 'ims.group.test']);
    }

    /** A business with its own portal switched off: it runs on the group's IMS domain. */
    private function company(string $name, array $attributes = []): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.Str::lower(Str::random(8)),
            'invoice_prefix' => strtoupper(Str::random(4)),
            'currency' => 'BDT',
            'is_active' => true,
            'investor_portal_enabled' => false,
            ...$attributes,
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function activeAccount(Company $company, string $password = self::PASSWORD): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => self::PHONE]);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => $password])->save();

        return $account;
    }
}
