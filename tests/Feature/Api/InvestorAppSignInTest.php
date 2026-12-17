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

    /** What the app sends: the same User-Agent on every phone, and a random id per install. */
    private const APP_HEADERS = ['User-Agent' => 'ZamZamOne/1.0 (Android 13; Nokia G10)', 'Accept-Language' => 'bn', 'Accept' => 'application/json', 'X-App-Install' => '6f1c2d4e-rahims-phone'];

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

    // ---- Cases from the owner's report ---------------------------------

    /** The app's normal traffic (home, lists, notifications …) must not use up the sign-in limit. */
    public function test_ordinary_app_traffic_does_not_block_signing_in(): void
    {
        $this->groupImsCompany();
        $account = $this->activeAccount($this->company('Beta'));

        foreach (range(1, 12) as $call) {
            $this->withHeaders(self::APP_HEADERS)->getJson('/api/v1/app/auth/code-options')->assertOk();
        }

        $this->appLogin(self::PHONE)->assertOk()->assertJsonPath('user.id', $account->id);
    }

    /** Wrong passwords typed by other app users must not lock this person out (every phone runs the same app). */
    public function test_failures_of_other_app_users_do_not_deny_this_person(): void
    {
        config(['login_protection.fingerprint_failures' => 3, 'login_protection.device_failures_per_minute' => 100]);
        $this->groupImsCompany();
        $account = $this->activeAccount($this->company('Beta'));

        foreach (['01811000001', '01811000002', '01811000003', '01811000004'] as $stranger) {
            $this->withHeaders(['X-App-Install' => 'phone-of-'.$stranger] + self::APP_HEADERS)
                ->postJson('/api/v1/app/auth/login', ['login' => $stranger, 'password' => 'wrong-password-1'])
                ->assertStatus(422);
        }

        $this->appLogin(self::PHONE)->assertOk()->assertJsonPath('user.id', $account->id);
    }

    /** A phone that signed in before is a known device: guessing at the number from elsewhere never locks it out. */
    public function test_a_phone_that_signed_in_before_is_not_locked_out_by_guessing_elsewhere(): void
    {
        config(['login_protection.account_failures' => 4, 'login_protection.fingerprint_failures' => 100]);
        $this->groupImsCompany();
        $account = $this->activeAccount($this->company('Beta'));

        $deviceToken = $this->appLogin(self::PHONE)->assertOk()->json('device_token');
        $this->assertNotEmpty($deviceToken, 'the app gets a device token to send back');

        foreach (range(1, 5) as $guess) {
            $this->withHeaders(['User-Agent' => 'curl/8', 'Accept' => 'application/json'])
                ->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => 'guess-'.$guess.'-abc']);
        }

        $this->withHeaders(self::APP_HEADERS + ['X-Device-Token' => $deviceToken])
            ->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('user.id', $account->id);
    }

    /** When the app really must wait, it is told so (and for how long), not a bare server error. */
    public function test_a_sign_in_that_must_wait_says_so_with_the_wait(): void
    {
        config(['login_protection.account_failures' => 3, 'login_protection.fingerprint_failures' => 100]);
        $this->groupImsCompany();
        $this->activeAccount($this->company('Beta'));

        foreach (range(1, 4) as $guess) {
            $this->withHeaders(['User-Agent' => 'curl/8', 'Accept' => 'application/json'])
                ->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => 'guess-'.$guess.'-abc']);
        }

        $this->appLogin(self::PHONE)
            ->assertStatus(429)
            ->assertJsonPath('error', 'too_many_attempts')
            ->assertJson(fn ($json) => $json->whereType('retry_after', 'integer')->etc());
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
