<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The IMS Android app API (docs/mobile-app/TRD.md §2): one sign-in for
 * everyone, the right side for each person, the web's access rules re-checked
 * on every request, and no company's data shown to someone who may not open it.
 */
class MobileAppApiTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '01711000777';

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 5000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    // ---- Sign-in -------------------------------------------------------

    public function test_staff_sign_in_by_email_opens_the_office_side(): void
    {
        $company = $this->imsCompany('Alpha');
        $staff = $this->staffOf($company, 'super_admin');

        $response = $this->postJson('/api/v1/app/auth/login', ['login' => $staff->email, 'password' => self::PASSWORD, 'device_name' => 'Pixel']);

        $response->assertOk()
            ->assertJsonPath('user.role', 'office')
            ->assertJsonPath('user.is_owner', true)
            ->assertJsonPath('user.erp_role', 'super_admin')
            ->assertJsonPath('user.has_ims_access', true)
            ->assertJsonPath('user.companies.0.id', $company->id);
        $this->assertSame(64, strlen((string) $response->json('token')));
        $this->assertSame(1, MobileAppToken::query()->where('user_id', $staff->id)->count());
        $this->assertNotSame($response->json('token'), MobileAppToken::query()->value('token_hash'), 'only the hash is stored');
    }

    public function test_investor_sign_in_by_phone_opens_the_investor_side(): void
    {
        $company = $this->portalCompany('Beta');
        $account = $this->activeAccount($company);

        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.role', 'investor')
            ->assertJsonPath('user.id', $account->id);
    }

    public function test_a_wrong_password_is_refused_the_same_way_for_both_sides(): void
    {
        $company = $this->imsCompany('Alpha');
        $staff = $this->staffOf($company, 'super_admin');
        $this->activeAccount($this->portalCompany('Beta'));

        $this->postJson('/api/v1/app/auth/login', ['login' => $staff->email, 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');
        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');
        $this->postJson('/api/v1/app/auth/login', ['login' => 'nobody@example.test', 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');

        $this->assertSame(0, MobileAppToken::query()->count());
    }

    public function test_erp_staff_without_ims_access_sign_in_as_staff_and_are_blocked_from_ims_routes(): void
    {
        $company = $this->imsCompany('Alpha');
        $staff = $this->staffOf($company, 'sales_staff');

        $login = $this->postJson('/api/v1/app/auth/login', ['login' => $staff->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.role', 'office')
            ->assertJsonPath('user.is_owner', false)
            ->assertJsonPath('user.erp_role', 'sales_staff')
            ->assertJsonPath('user.has_ims_access', false)
            ->assertJsonPath('user.companies.0.id', $company->id);

        $token = (string) $login->json('token');
        $this->assertContains('sales.view', $login->json('user.permissions'));

        $this->getJson('/api/v1/app/me', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('user.is_owner', false)
            ->assertJsonPath('user.has_ims_access', false);
        $this->getJson('/api/v1/app/profile', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('profile.is_owner', false)
            ->assertJsonPath('profile.erp_role', 'sales_staff');
        $this->getJson('/api/v1/app/office/notifications', $this->bearer($token))->assertOk();

        // IMS office endpoints still enforce ims.office.access.
        $this->getJson('/api/v1/app/office/home', $this->bearer($token))
            ->assertStatus(403)->assertJsonPath('error', 'no_permission');
        $this->getJson('/api/v1/app/office/investors', $this->bearer($token))
            ->assertStatus(403)->assertJsonPath('error', 'no_permission');
    }

    public function test_manager_signs_in_as_staff_with_ims_access(): void
    {
        $company = $this->imsCompany('Alpha');
        $manager = $this->staffOf($company, 'manager');

        $this->postJson('/api/v1/app/auth/login', ['login' => $manager->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.role', 'office')
            ->assertJsonPath('user.is_owner', false)
            ->assertJsonPath('user.erp_role', 'manager')
            ->assertJsonPath('user.has_ims_access', true);
    }

    public function test_staff_without_any_active_company_get_no_token(): void
    {
        $staff = User::factory()->create(['role' => 'sales_staff', 'password' => self::PASSWORD, 'is_active' => true]);
        $staff->companies()->detach();

        $this->postJson('/api/v1/app/auth/login', ['login' => $staff->email, 'password' => self::PASSWORD])
            ->assertStatus(403)->assertJsonPath('error', 'no_office_access');
        $this->assertSame(0, MobileAppToken::query()->count());
    }

    public function test_a_disabled_investor_account_cannot_sign_in(): void
    {
        $account = $this->activeAccount($this->portalCompany('Beta'));
        app(InvestorPortalAccountService::class)->disable($account);

        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => self::PASSWORD])
            ->assertStatus(422);
    }

    // ---- One-time codes (C4, C5) ---------------------------------------

    public function test_an_investor_signs_in_with_an_sms_code(): void
    {
        $company = $this->portalCompany('Beta', withSms: true);
        $account = $this->activeAccount($company);
        $code = $this->catchSmsCode();

        $this->getJson('/api/v1/app/auth/code-options')->assertOk()->assertJsonPath('sms', true);
        $this->postJson('/api/v1/app/auth/code/send', ['phone' => self::PHONE])
            ->assertOk()->assertJsonPath('valid_minutes', InvestorPortalAccountService::CODE_VALID_MINUTES);
        $this->assertNotNull($code->value);

        $this->postJson('/api/v1/app/auth/code/verify', ['phone' => self::PHONE, 'code' => '000000' === $code->value ? '111111' : '000000'])
            ->assertStatus(422)->assertJsonPath('error', 'code_invalid');
        $this->postJson('/api/v1/app/auth/code/verify', ['phone' => self::PHONE, 'code' => $code->value, 'device_name' => 'Pixel'])
            ->assertOk()->assertJsonPath('user.role', 'investor')->assertJsonPath('user.id', $account->id);

        // A code works once.
        $this->postJson('/api/v1/app/auth/code/verify', ['phone' => self::PHONE, 'code' => $code->value])
            ->assertStatus(422);
        $this->assertSame(1, MobileAppToken::query()->count());
    }

    public function test_send_code_answers_the_same_for_an_unknown_phone(): void
    {
        $this->activeAccount($this->portalCompany('Beta', withSms: true));
        $code = $this->catchSmsCode();

        $known = $this->postJson('/api/v1/app/auth/code/send', ['phone' => self::PHONE])->assertOk()->json('message');
        $code->value = null;
        $unknown = $this->postJson('/api/v1/app/auth/code/send', ['phone' => '01799999999'])->assertOk()->json('message');

        $this->assertSame($known, $unknown);
        $this->assertNull($code->value, 'no SMS for a phone with no account');
    }

    public function test_codes_are_refused_when_no_company_can_send_them(): void
    {
        $this->activeAccount($this->portalCompany('Beta'));

        $this->getJson('/api/v1/app/auth/code-options')->assertOk()->assertJsonPath('sms', false);
        $this->postJson('/api/v1/app/auth/code/send', ['phone' => self::PHONE])
            ->assertStatus(422)->assertJsonPath('error', 'unavailable');
        $this->postJson('/api/v1/app/auth/password/send', ['by' => 'sms', 'contact' => self::PHONE])
            ->assertStatus(422)->assertJsonPath('error', 'unavailable');
    }

    public function test_forgot_password_sets_a_new_password_and_ends_old_sessions(): void
    {
        $company = $this->portalCompany('Beta', withSms: true);
        $account = $this->activeAccount($company);
        $old = $this->tokenFor($account);
        $code = $this->catchSmsCode();

        $this->postJson('/api/v1/app/auth/password/send', ['by' => 'sms', 'contact' => self::PHONE])->assertOk();
        $this->assertNotNull($code->value);

        $this->postJson('/api/v1/app/auth/password/reset', [
            'by' => 'sms', 'contact' => self::PHONE, 'code' => $code->value,
            'password' => 'short', 'password_confirmation' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $new = 'another-strong-password-2';
        $response = $this->postJson('/api/v1/app/auth/password/reset', [
            'by' => 'sms', 'contact' => self::PHONE, 'code' => $code->value,
            'password' => $new, 'password_confirmation' => $new,
        ])->assertOk()->assertJsonPath('user.id', $account->id);

        $this->getJson('/api/v1/app/me', $this->bearer($old))->assertStatus(401);
        $this->getJson('/api/v1/app/me', $this->bearer((string) $response->json('token')))->assertOk();
        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => $new])->assertOk();
    }

    public function test_a_wrong_reset_code_changes_nothing(): void
    {
        $account = $this->activeAccount($this->portalCompany('Beta', withSms: true));
        $code = $this->catchSmsCode();
        $this->postJson('/api/v1/app/auth/password/send', ['by' => 'sms', 'contact' => self::PHONE])->assertOk();

        $this->postJson('/api/v1/app/auth/password/reset', [
            'by' => 'sms', 'contact' => self::PHONE, 'code' => '000000' === $code->value ? '111111' : '000000',
            'password' => 'another-strong-password-2', 'password_confirmation' => 'another-strong-password-2',
        ])->assertStatus(422)->assertJsonPath('error', 'code_invalid');

        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('user.id', $account->id);
    }

    // ---- Tokens --------------------------------------------------------

    public function test_requests_without_a_live_token_are_refused(): void
    {
        $this->getJson('/api/v1/app/me')->assertStatus(401);
        $this->getJson('/api/v1/app/office/home', ['Authorization' => 'Bearer nope'])->assertStatus(401);
    }

    public function test_sign_out_ends_the_token(): void
    {
        $staff = $this->staffOf($this->imsCompany('Alpha'), 'super_admin');
        $token = $this->tokenFor($staff);

        $this->postJson('/api/v1/app/auth/logout', [], $this->bearer($token))->assertOk();
        $this->getJson('/api/v1/app/me', $this->bearer($token))->assertStatus(401);
    }

    public function test_a_new_password_signs_the_app_out(): void
    {
        $staff = $this->staffOf($this->imsCompany('Alpha'), 'super_admin');
        $staffToken = $this->tokenFor($staff);
        $account = $this->activeAccount($this->portalCompany('Beta'));
        $investorToken = $this->tokenFor($account);

        $staff->forceFill(['password' => 'another-strong-password'])->save();
        $account->forceFill(['password' => 'another-strong-password'])->save();

        $this->getJson('/api/v1/app/me', $this->bearer($staffToken))->assertStatus(401);
        $this->getJson('/api/v1/app/me', $this->bearer($investorToken))->assertStatus(401);
    }

    public function test_losing_ims_permission_blocks_ims_routes_and_losing_company_access_ends_the_session(): void
    {
        $company = $this->imsCompany('Alpha');
        $staff = $this->staffOf($company, 'super_admin');
        $token = $this->tokenFor($staff);
        // The ERP never lets the last active Super Admin be demoted.
        $this->staffOf($company, 'super_admin');

        $staff->forceFill(['role' => 'sales_staff'])->save();
        $staff->companies()->updateExistingPivot($company->id, ['role' => 'sales_staff']);

        // Demoted to sales_staff: IMS endpoints are refused, /me reflects the new role.
        $this->getJson('/api/v1/app/office/home', $this->bearer($token))
            ->assertStatus(403)->assertJsonPath('error', 'no_permission');
        $this->getJson('/api/v1/app/me', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('user.is_owner', false)
            ->assertJsonPath('user.has_ims_access', false);

        // Removing all company access ends the session and deletes the token.
        $staff->companies()->detach();
        $this->getJson('/api/v1/app/me', $this->bearer($token))->assertStatus(401);
        $this->assertSame(0, MobileAppToken::query()->count());
    }

    public function test_each_side_only_opens_its_own_endpoints(): void
    {
        $staffToken = $this->tokenFor($this->staffOf($this->imsCompany('Alpha'), 'super_admin'));
        $investorToken = $this->tokenFor($this->activeAccount($this->portalCompany('Beta')));

        $this->getJson('/api/v1/app/investor/home', $this->bearer($staffToken))->assertStatus(403);
        $this->getJson('/api/v1/app/office/home', $this->bearer($investorToken))->assertStatus(403);
    }

    // ---- Figures -------------------------------------------------------

    public function test_office_home_answers_with_the_tiles_and_the_to_do_list(): void
    {
        $token = $this->tokenFor($this->staffOf($this->imsCompany('Alpha'), 'super_admin'));

        $this->getJson('/api/v1/app/office/home', $this->bearer($token))
            ->assertOk()
            ->assertJsonStructure(['currency', 'investment_pool', 'office_pending', 'todo', 'companies'])
            ->assertJsonPath('website_online', null);

        $this->getJson('/api/v1/app/office/investment', $this->bearer($token))
            ->assertOk()
            ->assertJsonStructure(['totals', 'companies']);
    }

    public function test_office_figures_only_cover_companies_the_person_may_open(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $this->imsCompany('Gamma');
        $manager = $this->staffOf($alpha, 'manager');

        $response = $this->getJson('/api/v1/app/office/investment', $this->bearer($this->tokenFor($manager)))->assertOk();

        $this->assertSame([$alpha->id], array_column($response->json('companies'), 'id'));
    }

    public function test_company_picker_narrows_the_office_figures_to_one_company(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $gamma = $this->imsCompany('Gamma');
        $token = $this->tokenFor($this->staffOf($alpha, 'super_admin'));

        $all = $this->getJson('/api/v1/app/office/investment', $this->bearer($token))->assertOk();
        $this->assertContains($gamma->id, array_column($all->json('companies'), 'id'));
        $this->assertContains($alpha->id, array_column($all->json('companies'), 'id'));
        $this->assertContains($gamma->id, array_column($all->json('company_options'), 'id'));
        $this->assertNull($all->json('selected_company'));

        $one = $this->getJson('/api/v1/app/office/investment?company='.$gamma->id, $this->bearer($token))->assertOk();
        $this->assertSame([$gamma->id], array_column($one->json('companies'), 'id'));
        $this->assertSame($gamma->id, $one->json('selected_company'));
        $this->assertGreaterThanOrEqual(2, count($one->json('company_options')));

        $this->getJson('/api/v1/app/office/home?company='.$alpha->id, $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('companies', 1)
            ->assertJsonPath('selected_company', $alpha->id);
    }

    public function test_company_picker_never_opens_a_company_the_person_may_not_open(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $gamma = $this->imsCompany('Gamma');
        $manager = $this->staffOf($alpha, 'manager');

        $response = $this->getJson('/api/v1/app/office/investment?company='.$gamma->id, $this->bearer($this->tokenFor($manager)))->assertOk();

        $this->assertNull($response->json('selected_company'));
        $this->assertSame([$alpha->id], array_column($response->json('companies'), 'id'));
    }

    public function test_a_username_signs_staff_and_investors_in_from_the_one_field(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $staff = $this->staffOf($alpha, 'super_admin');
        $staff->forceFill(['username' => 'boss.one'])->saveQuietly();

        $this->postJson('/api/v1/app/auth/login', ['login' => 'Boss.One', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('user.role', 'office');

        $this->postJson('/api/v1/app/auth/login', ['login' => 'boss.one', 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');
    }

    public function test_a_username_is_set_with_the_password_and_never_taken_twice(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $one = $this->staffOf($alpha, 'super_admin');
        $two = $this->staffOf($alpha, 'manager');

        $this->postJson('/api/v1/app/profile/username', ['username' => 'Nice.Name', 'current_password' => self::PASSWORD], $this->bearer($this->tokenFor($one)))
            ->assertOk()->assertJsonPath('username', 'nice.name');
        $this->assertSame('nice.name', $one->fresh()->username);

        $this->postJson('/api/v1/app/profile/username', ['username' => 'nice.name', 'current_password' => self::PASSWORD], $this->bearer($this->tokenFor($two)))
            ->assertStatus(422)->assertJsonValidationErrors('username');

        $this->postJson('/api/v1/app/profile/username', ['username' => '017123456', 'current_password' => self::PASSWORD], $this->bearer($this->tokenFor($two)))
            ->assertStatus(422)->assertJsonValidationErrors('username');

        $this->postJson('/api/v1/app/profile/username', ['username' => 'fine.name', 'current_password' => 'wrong'], $this->bearer($this->tokenFor($two)))
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->assertNull($two->fresh()->username);
    }

    public function test_a_profile_picture_is_set_shown_only_to_its_owner_and_removed(): void
    {
        Storage::fake('local');
        $alpha = $this->imsCompany('Alpha');
        $one = $this->staffOf($alpha, 'super_admin');
        $two = $this->staffOf($alpha, 'manager');
        $mine = $this->bearer($this->tokenFor($one));
        $json = $mine + ['Accept' => 'application/json'];

        $this->getJson('/api/v1/app/profile/photo', $mine)->assertStatus(404);
        $this->getJson('/api/v1/app/profile', $mine)->assertJsonPath('profile.has_photo', false);

        $this->post('/api/v1/app/profile/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)], $json)->assertOk();
        $first = $one->fresh()->avatar_path;
        $this->assertNotNull($first);
        Storage::disk('local')->assertExists($first);
        $this->getJson('/api/v1/app/profile', $mine)->assertJsonPath('profile.has_photo', true);
        $this->get('/api/v1/app/profile/photo', $mine)->assertOk();

        // Replacing deletes the old file; another person never gets this one.
        $this->post('/api/v1/app/profile/photo', ['photo' => UploadedFile::fake()->image('me2.png', 200, 200)], $json)->assertOk();
        Storage::disk('local')->assertMissing($first);
        $this->getJson('/api/v1/app/profile/photo', $this->bearer($this->tokenFor($two)))->assertStatus(404);

        // Not a picture: refused, nothing changes.
        $before = $one->fresh()->avatar_path;
        $this->post('/api/v1/app/profile/photo', ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], $json)->assertStatus(422);
        $this->assertSame($before, $one->fresh()->avatar_path);

        $this->deleteJson('/api/v1/app/profile/photo', [], $mine)->assertOk();
        $this->assertNull($one->fresh()->avatar_path);
        Storage::disk('local')->assertMissing($before);
    }

    public function test_investor_home_shows_only_the_persons_own_money(): void
    {
        $company = $this->portalCompany('Beta');
        $token = $this->tokenFor($this->activeAccount($company));
        $this->investor($company, '01711000999', 'Someone else');

        $this->getJson('/api/v1/app/investor/home', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('currency', 'BDT')
            ->assertJsonPath('active', true)
            ->assertJsonPath('projects', 0)
            ->assertJsonStructure(['capital_at_work', 'profit_received', 'profit_pending']);

        $this->getJson('/api/v1/app/investor/projects', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items', []);
    }

    // ---- Office lists and money (O3–O8) ----------------------------------

    public function test_office_lists_show_only_companies_the_person_may_open(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $gamma = $this->imsCompany('Gamma');
        $mine = $this->investor($alpha, '01711000101', 'Karim');
        $other = $this->investor($gamma, '01711000102', 'Hidden');
        $this->project($alpha, 'P-A');
        $this->project($gamma, 'P-G');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $investors = $this->getJson('/api/v1/app/office/investors', $this->bearer($token))->assertOk();
        $this->assertSame(['Karim'], array_column($investors->json('items'), 'name'));

        $this->getJson('/api/v1/app/office/investors?q=kar', $this->bearer($token))->assertOk()->assertJsonCount(1, 'items');
        $this->getJson('/api/v1/app/office/investors?q=zzz', $this->bearer($token))->assertOk()->assertJsonCount(0, 'items');

        $projects = $this->getJson('/api/v1/app/office/projects', $this->bearer($token))->assertOk();
        $this->assertSame(['P-A'], array_column($projects->json('items'), 'code'));

        $this->getJson("/api/v1/app/office/investors/{$alpha->id}/{$mine->id}", $this->bearer($token))
            ->assertOk()->assertJsonPath('name', 'Karim')->assertJsonPath('lifetime_invested', '0.00');
        $this->getJson("/api/v1/app/office/investors/{$gamma->id}/{$other->id}", $this->bearer($token))->assertNotFound();
        // Another company's investor id under my company is not found either.
        $this->getJson("/api/v1/app/office/investors/{$alpha->id}/{$other->id}", $this->bearer($token))->assertNotFound();
    }

    public function test_money_waiting_is_listed_and_confirmed_with_the_web_rules(): void
    {
        $company = $this->imsCompany('Alpha');
        $investor = $this->investor($company, '01711000201', 'Salma');
        $investor->forceFill(['kyc_status' => Investor::KYC_VERIFIED])->save();
        $pending = $this->pendingInvestment($company, $investor, 50000);
        $manager = $this->tokenFor($this->staffOf($company, 'manager'));

        $this->getJson('/api/v1/app/office/money', $this->bearer($manager))
            ->assertOk()
            ->assertJsonPath('items.0.kind', 'investment')
            ->assertJsonPath('items.0.amount', '50000.00')
            ->assertJsonPath('items.0.can_confirm', true);

        // An accountant sees the list (ims.reconcile) but may not confirm.
        $accountant = $this->tokenFor($this->staffOf($company, 'accountant'));
        $this->getJson('/api/v1/app/office/money', $this->bearer($accountant))->assertOk()->assertJsonPath('items.0.can_confirm', false);
        $this->postJson("/api/v1/app/office/money/{$company->id}/investment/{$pending->id}/confirm", [], $this->bearer($accountant))->assertForbidden();
        $this->assertSame(Investment::STATUS_PENDING, $pending->fresh()->status);

        $this->postJson("/api/v1/app/office/money/{$company->id}/investment/{$pending->id}/confirm", [], $this->bearer($manager))->assertOk();
        $this->assertSame(Investment::STATUS_ACTIVE, $pending->fresh()->status);

        $this->postJson("/api/v1/app/office/money/{$company->id}/investment/{$pending->id}/confirm", [], $this->bearer($manager))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
    }

    public function test_office_to_do_lines_come_back_in_the_apps_language(): void
    {
        $company = $this->imsCompany('Alpha');
        $investor = $this->investor($company, '01711000202', 'Rima');
        $this->pendingInvestment($company, $investor, 50000);
        $token = $this->tokenFor($this->staffOf($company, 'super_admin'));

        $line = fn (array $headers): ?string => collect($this->getJson('/api/v1/app/office/home', $headers)->assertOk()->json('todo'))
            ->firstWhere('key', 'pending_money')['label'] ?? null;

        $this->assertSame(__('Money to confirm (investments waiting)', [], 'bn'), $line($this->bearer($token) + ['Accept-Language' => 'bn']));
        $this->assertSame('Money to confirm (investments waiting)', $line($this->bearer($token) + ['Accept-Language' => 'en']));
    }

    public function test_to_do_lines_say_since_when_and_health_flags_approvals_past_the_48_hour_target(): void
    {
        $company = $this->imsCompany('Alpha');
        $this->travelTo(now()->subDays(5));
        $this->pendingInvestment($company, $this->investor($company, '01711000203', 'Rima'), 50000);
        $this->travelBack();
        $token = $this->tokenFor($this->staffOf($company, 'super_admin'));

        $home = $this->getJson('/api/v1/app/office/home', $this->bearer($token))->assertOk();
        $line = collect($home->json('todo'))->firstWhere('key', 'pending_money');
        $this->assertNotNull($line['oldest_at']);
        $this->assertSame(5, (int) \Carbon\CarbonImmutable::parse($line['oldest_at'])->startOfDay()->diffInDays(today()));

        $home->assertJsonPath('health.status', 'red')
            ->assertJsonPath('health.areas.approvals', 'red')
            ->assertJsonPath('health.approval_sla_days', 2);
        $alert = collect($home->json('health.alerts'))->firstWhere('key', 'approvals_overdue');
        $this->assertSame(1, $alert['count']);
        $this->assertSame(5, $alert['days']);
        $this->assertIsArray($home->json('sales_today'));
    }

    public function test_investor_page_shows_payout_accounts_masked_and_notifications_say_where_a_tap_goes(): void
    {
        $company = $this->imsCompany('Alpha');
        $investor = $this->investor($company, '01711000204', 'Rima');
        app(\App\Services\CompanyContext::class)->within($company, function () use ($company, $investor): void {
            $investor->bankAccounts()->create(['company_id' => $company->id, 'type' => 'bank', 'bank_name' => 'City Bank', 'account_name' => 'Rima', 'account_number' => '1234567890']);
            $investor->bankAccounts()->create(['company_id' => $company->id, 'type' => 'mfs', 'mfs_provider' => 'bkash', 'mfs_number' => '01711000204']);
        });
        $staff = $this->staffOf($company, 'super_admin');
        $token = $this->tokenFor($staff);

        $detail = $this->getJson("/api/v1/app/office/investors/{$company->id}/{$investor->id}", $this->bearer($token))->assertOk();
        $this->assertSame(['•••• 7890', '•••• 0204'], array_column($detail->json('payout_accounts'), 'number_masked'));
        $this->assertSame('bKash', $detail->json('payout_accounts.1.provider'));
        $this->assertStringNotContainsString('1234567890', $detail->getContent());

        \Filament\Notifications\Notification::make()->title('Late')->viewData(['app_target' => 'warehouse'])->sendToDatabase($staff);
        \Filament\Notifications\Notification::make()->title('Plain')->sendToDatabase($staff);
        $items = collect($this->getJson('/api/v1/app/office/notifications', $this->bearer($token))->assertOk()->json('items'));
        $this->assertSame('warehouse', $items->firstWhere('title', 'Late')['target']);
        $this->assertNull($items->firstWhere('title', 'Plain')['target']);
    }

    public function test_a_tap_marks_a_notification_read_and_server_alerts_get_a_plain_title(): void
    {
        $company = $this->imsCompany('Alpha');
        $staff = $this->staffOf($company, 'super_admin');
        $other = $this->staffOf($company, 'manager');
        $token = $this->tokenFor($staff);

        \Filament\Notifications\Notification::make()->title('One')->sendToDatabase($staff);
        \Filament\Notifications\Notification::make()->title('Two')->sendToDatabase($staff);
        \Filament\Notifications\Notification::make()->title('Theirs')->sendToDatabase($other);
        $error = \App\Models\DeploymentError::query()->create(['source' => 'backup:health:daily', 'message' => 'Disk full', 'details' => 'trace', 'occurred_at' => now()]);
        $staff->notify(new \App\Notifications\DeploymentErrorAlert($error));

        // CEO-030: a server alert reads in plain words; its technical source stays in the body.
        $items = collect($this->getJson('/api/v1/app/office/notifications', $this->bearer($token))->assertOk()->json('items'));
        $alert = $items->firstWhere('title', 'Server alert for the tech team');
        $this->assertNotNull($alert);
        $this->assertStringContainsString('backup:health:daily', $alert['body']);
        $this->assertNull($items->firstWhere('title', 'Deploy error: backup:health:daily'));

        $one = $items->firstWhere('title', 'One')['id'];
        $this->postJson("/api/v1/app/office/notifications/{$one}/read", [], $this->bearer($token))->assertOk();
        $this->assertNotNull($staff->notifications()->whereKey($one)->value('read_at'));
        $this->assertSame(2, $staff->unreadNotifications()->count());

        // Someone else's notification is not found.
        $theirs = $other->notifications()->value('id');
        $this->postJson("/api/v1/app/office/notifications/{$theirs}/read", [], $this->bearer($token))->assertNotFound();
        $this->assertNull($other->notifications()->whereKey($theirs)->value('read_at'));

        $this->postJson('/api/v1/app/office/notifications/read-all', [], $this->bearer($token))->assertOk();
        $this->assertSame(0, $staff->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_removing_waiting_money_needs_a_reason(): void
    {
        $company = $this->imsCompany('Alpha');
        $pending = $this->pendingInvestment($company, $this->investor($company, '01711000301'), 1000);
        $token = $this->tokenFor($this->staffOf($company, 'manager'));
        $url = "/api/v1/app/office/money/{$company->id}/investment/{$pending->id}/remove";

        $this->postJson($url, ['reason' => 'no'], $this->bearer($token))->assertStatus(422);
        $this->assertNotNull($pending->fresh());

        $this->postJson($url, ['reason' => 'The money never came'], $this->bearer($token))->assertOk();
        $this->assertNull(Investment::query()->find($pending->id));
    }

    public function test_staff_without_investment_rights_cannot_open_the_lists(): void
    {
        $company = $this->imsCompany('Alpha');
        $staff = $this->staffOf($company, 'manager');
        $token = $this->tokenFor($staff);
        $staff->forceFill(['role' => 'sales_staff'])->save();
        $staff->companies()->updateExistingPivot($company->id, ['role' => 'sales_staff']);

        // Without IMS office access, IMS office routes return 403 while ERP staff stay signed in.
        $this->getJson('/api/v1/app/office/investors', $this->bearer($token))
            ->assertStatus(403)->assertJsonPath('error', 'no_permission');
    }

    // ---- Investor pages (I3–I6, C8) -------------------------------------

    public function test_investor_pages_answer_with_the_persons_own_records(): void
    {
        $company = $this->portalCompany('Beta');
        $account = $this->activeAccount($company);
        $token = $this->tokenFor($account);

        foreach (['payouts', 'statement', 'documents', 'notifications'] as $page) {
            $this->getJson('/api/v1/app/investor/'.$page, $this->bearer($token))->assertOk()->assertJsonPath('ok', true);
        }

        $account->notify(new \App\Notifications\ImsPortalNotification('investment_confirmed', 'Money received', 'We got your money.', null));
        $this->getJson('/api/v1/app/investor/notifications', $this->bearer($token))
            ->assertOk()->assertJsonPath('items.0.title', 'Money received')->assertJsonPath('items.0.read', false);
    }

    public function test_an_investor_cannot_open_another_persons_project_or_document(): void
    {
        $company = $this->portalCompany('Beta');
        $token = $this->tokenFor($this->activeAccount($company));
        $project = $this->project($company, 'P-B');
        $stranger = $this->investor($company, '01711000401', 'Stranger');
        Investment::query()->create(['company_id' => $company->id, 'project_id' => $project->id, 'investor_id' => $stranger->id, 'amount' => 1000, 'payment_method' => 'bank', 'invested_at' => now()->toDateString()]);
        $document = \App\Models\InvestmentDocument::query()->withoutGlobalScopes()->forceCreate([
            'company_id' => $company->id,
            'documentable_type' => $stranger->getMorphClass(),
            'documentable_id' => $stranger->id,
            'category' => 'other',
            'file_path' => $company->storageRoot().'/private/investments/secret.pdf',
        ]);

        // A running project the person has no money in is not theirs to see.
        $this->getJson("/api/v1/app/investor/projects/{$company->id}/{$project->id}", $this->bearer($token))->assertNotFound();
        $this->getJson("/api/v1/app/investor/documents/{$company->id}/{$document->id}/download", $this->bearer($token))->assertNotFound();
        // A company the person has no account in.
        $other = $this->portalCompany('Delta');
        $this->getJson("/api/v1/app/investor/projects/{$other->id}/{$project->id}", $this->bearer($token))->assertNotFound();
    }

    public function test_an_investor_sees_their_own_project(): void
    {
        $company = $this->portalCompany('Beta');
        $account = $this->activeAccount($company);
        $project = $this->project($company, 'P-MINE');
        Investment::query()->create(['company_id' => $company->id, 'project_id' => $project->id, 'investor_id' => $account->investor_id, 'amount' => 25000, 'payment_method' => 'bank', 'invested_at' => now()->toDateString()]);

        $this->getJson("/api/v1/app/investor/projects/{$company->id}/{$project->id}", $this->bearer($this->tokenFor($account)))
            ->assertOk()
            ->assertJsonPath('plan.code', 'P-MINE')
            ->assertJsonPath('follows', true);
    }

    public function test_project_cards_carry_the_persons_money_home_says_when_the_next_profit_can_come_and_the_share_is_explained(): void
    {
        $company = $this->portalCompany('Beta');
        $account = $this->activeAccount($company);
        $token = $this->tokenFor($account);
        $project = $this->project($company, 'P-NEXT');
        $project->forceFill(['end_date' => now()->addDays(20)->toDateString()])->save();
        $later = $this->project($company, 'P-LATER');
        $later->forceFill(['end_date' => now()->addDays(90)->toDateString()])->save();
        foreach ([[$project, 25000], [$project, 5000], [$later, 10000]] as [$p, $amount]) {
            Investment::query()->create(['company_id' => $company->id, 'project_id' => $p->id, 'investor_id' => $account->investor_id, 'amount' => $amount, 'payment_method' => 'bank', 'invested_at' => now()->toDateString()]);
        }

        // Profit can only come after a project ends, so Home names the soonest end date (INV-005/011).
        $this->getJson('/api/v1/app/investor/home', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('next_settlement.project', 'P-NEXT — Project P-NEXT')
            ->assertJsonPath('next_settlement.end_date', now()->addDays(20)->toDateString());

        // Each card says what the person put in (INV-008), keyed like the statement lines.
        $items = collect($this->getJson('/api/v1/app/investor/projects', $this->bearer($token))->assertOk()->json('items'))->keyBy('code');
        $this->assertSame('30000.00', $items['P-NEXT']['my_capital']);
        $this->assertSame('10000.00', $items['P-LATER']['my_capital']);
        $this->assertSame('0.00', $items['P-NEXT']['my_profit']);
        $this->assertSame($company->id.':'.$project->id, $items['P-NEXT']['key']);

        // The detail sends what the plain "how your share is worked out" line needs (INV-005).
        $this->getJson("/api/v1/app/investor/projects/{$company->id}/{$project->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonStructure(['figures' => ['investor_pool', 'my_capital_percent', 'investor_share_percent']]);
    }

    // ---- Profile and password change (C10) -----------------------------

    public function test_profile_shows_the_persons_own_details_on_both_sides(): void
    {
        $staff = $this->staffOf($this->imsCompany('Alpha'), 'super_admin');
        $account = $this->activeAccount($this->portalCompany('Beta'));

        $this->getJson('/api/v1/app/profile', $this->bearer($this->tokenFor($staff)))
            ->assertOk()->assertJsonPath('profile.role', 'office')->assertJsonPath('profile.email', $staff->email);
        $this->getJson('/api/v1/app/profile', $this->bearer($this->tokenFor($account)))
            ->assertOk()->assertJsonPath('profile.role', 'investor')->assertJsonPath('profile.phone', self::PHONE);
    }

    public function test_an_investor_changes_the_password_and_only_this_phone_stays_signed_in(): void
    {
        $account = $this->activeAccount($this->portalCompany('Beta'));
        $thisPhone = $this->tokenFor($account);
        $otherPhone = $this->tokenFor($account);
        $new = 'another-strong-password-2';

        $response = $this->postJson('/api/v1/app/profile/password', [
            'current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new,
        ], $this->bearer($thisPhone))->assertOk();

        $fresh = (string) $response->json('token');
        $this->assertSame(64, strlen($fresh));
        $this->getJson('/api/v1/app/me', $this->bearer($thisPhone))->assertStatus(401);
        $this->getJson('/api/v1/app/me', $this->bearer($otherPhone))->assertStatus(401);
        $this->getJson('/api/v1/app/me', $this->bearer($fresh))->assertOk();
        $this->assertSame(1, MobileAppToken::query()->count());
        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => $new])->assertOk();
    }

    public function test_a_wrong_current_password_or_a_weak_one_changes_nothing(): void
    {
        $staff = $this->staffOf($this->imsCompany('Alpha'), 'super_admin');
        $staffToken = $this->tokenFor($staff);
        $account = $this->activeAccount($this->portalCompany('Beta'));
        $investorToken = $this->tokenFor($account);
        $new = 'another-strong-password-2';

        foreach ([$staffToken, $investorToken] as $token) {
            $this->postJson('/api/v1/app/profile/password', [
                'current_password' => 'wrong-password', 'password' => $new, 'password_confirmation' => $new,
            ], $this->bearer($token))->assertStatus(422)->assertJsonValidationErrors('current_password');
        }

        $this->postJson('/api/v1/app/profile/password', [
            'current_password' => self::PASSWORD, 'password' => 'short', 'password_confirmation' => 'short',
        ], $this->bearer($investorToken))->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/app/profile/password', [
            'current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => 'different-password-3',
        ], $this->bearer($staffToken))->assertStatus(422)->assertJsonValidationErrors('password');

        $this->getJson('/api/v1/app/me', $this->bearer($staffToken))->assertOk();
        $this->getJson('/api/v1/app/me', $this->bearer($investorToken))->assertOk();
        $this->postJson('/api/v1/app/auth/login', ['login' => $staff->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => self::PASSWORD])->assertOk();
    }

    public function test_staff_change_the_password_and_get_a_new_token(): void
    {
        $staff = $this->staffOf($this->imsCompany('Alpha'), 'super_admin');
        $old = $this->tokenFor($staff);
        $new = 'another-strong-password-2';

        $fresh = (string) $this->postJson('/api/v1/app/profile/password', [
            'current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new,
        ], $this->bearer($old))->assertOk()->json('token');

        $this->getJson('/api/v1/app/me', $this->bearer($old))->assertStatus(401);
        $this->getJson('/api/v1/app/office/home', $this->bearer($fresh))->assertOk();
        $this->postJson('/api/v1/app/auth/login', ['login' => $staff->email, 'password' => $new])->assertOk();
    }

    public function test_five_wrong_investor_guesses_lock_the_password_change(): void
    {
        $account = $this->activeAccount($this->portalCompany('Beta'));
        $token = $this->tokenFor($account);
        $new = 'another-strong-password-2';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/app/profile/password', [
                'current_password' => 'wrong-'.$i, 'password' => $new, 'password_confirmation' => $new,
            ], $this->bearer($token))->assertStatus(422);
        }

        // Even the right password is refused while locked (the portal's own limiter key).
        $this->postJson('/api/v1/app/profile/password', [
            'current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new,
        ], $this->bearer($token))->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->postJson('/api/v1/app/auth/login', ['login' => self::PHONE, 'password' => self::PASSWORD])->assertOk();
    }

    // ---- Helpers -------------------------------------------------------

    private function project(Company $company, string $code): InvestmentProject
    {
        return InvestmentProject::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'project_code' => $code,
            'name' => 'Project '.$code,
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'status' => 'running',
        ]);
    }

    private function pendingInvestment(Company $company, Investor $investor, int $amount): Investment
    {
        $project = $this->project($company, 'P-'.uniqid());

        return Investment::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'investor_id' => $investor->id,
            'amount' => $amount,
            'payment_method' => 'bank',
            'invested_at' => now()->toDateString(),
            'status' => Investment::STATUS_PENDING,
        ]);
    }

    private function imsCompany(string $name): Company
    {
        return $this->company($name, ['ims_enabled' => true, 'ims_domain' => 'ims-'.strtolower($name).'.test']);
    }

    private function portalCompany(string $name, bool $withSms = false): Company
    {
        return $this->company($name, ['investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-'.strtolower($name).'.test'], $withSms);
    }

    /** Catches the 6-digit code of the next SMS; ->value stays null when none is sent. */
    private function catchSmsCode(): object
    {
        $box = new \stdClass;
        $box->value = null;

        Http::fake(['sms.example.test/*' => function ($request) use ($box) {
            preg_match('/\b(\d{6})\b/', urldecode($request->url()), $matches);
            $box->value = $matches[1] ?? null;

            return Http::response('OK', 200);
        }]);

        return $box;
    }

    private function company(string $name, array $attributes = [], bool $withSms = false): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'M'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            ...$attributes,
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => $withSms ? [
                'sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}',
                'sms_api_key' => 'key',
                'sms_sender_id' => 'INV',
            ] : [],
        ]);

        return $company;
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'password' => self::PASSWORD]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    private function investor(Company $company, string $phone, string $name = 'Rahim'): Investor
    {
        return Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone]);
    }

    private function activeAccount(Company $company): InvestorPortalAccount
    {
        $account = app(InvestorPortalAccountService::class)->ensureAccount($this->investor($company, self::PHONE));
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();

        return $account;
    }

    private function tokenFor(User|InvestorPortalAccount $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
