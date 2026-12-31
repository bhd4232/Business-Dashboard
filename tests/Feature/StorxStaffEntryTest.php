<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateResellerPortal;
use App\Http\Middleware\ResolveCompanyFromApiKey;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\ResellerStaffEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * "Open portal as reseller" for a company on StorX (2026-12-31): the old portal's address leads to storx.cc, so the
 * staff link goes to the StorX panel, whose server trades the one-time token for a panel login that carries the staff
 * member.
 */
class StorxStaffEntryTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $reseller;

    private User $staff;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.storx.domain' => 'storx.example.test']);
        $this->company = Company::query()->create([
            'name' => 'Entry Co', 'slug' => 'entry-co', 'domain' => 'entry-co.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'ENC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
            'reseller_module_enabled' => true, 'reseller_portal_domain' => 'reseller.entry-co.example.test',
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false]);
        app(CompanyContext::class)->set($this->company);
        $this->reseller = $this->makeReseller('01911220001');
        $this->staff = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    public function test_without_a_storx_key_the_link_still_goes_to_the_old_portal(): void
    {
        $this->assertStringStartsWith('http://reseller.entry-co.example.test/portal/staff-entry/', $this->link());
    }

    public function test_with_a_storx_key_the_link_goes_to_the_storx_panel_and_signs_staff_in_once(): void
    {
        $this->storx();
        $link = $this->link();
        $this->assertStringStartsWith('https://app.storx.example.test/staff-entry/', $link);

        $answer = $this->api('POST', 'staff-entry', ['token' => Str::afterLast($link, '/')])->assertOk()
            ->assertJsonPath('data.staff_name', $this->staff->name)
            ->assertJsonPath('data.device_token', null);
        $login = $answer->json('data.token');

        $this->api('GET', 'me', [], $login)->assertOk()->assertJsonPath('data.role', 'owner')->assertJsonPath('data.opened_by', $this->staff->name);
        $entered = AuditLog::query()->withoutGlobalScopes()->where('action', 'reseller.portal_staff_entered')->sole();
        $this->assertSame($this->staff->id, (int) $entered->user_id);

        // The same link again signs nobody in.
        $this->api('POST', 'staff-entry', ['token' => Str::afterLast($link, '/')])->assertStatus(422)->assertJsonPath('error', 'staff_link_expired');
        $this->api('POST', 'staff-entry', ['token' => 'not-a-token'])->assertStatus(422)->assertJsonPath('error', 'staff_link_expired');

        // The reseller's own login is not marked.
        $own = $this->api('POST', 'login', ['identifier' => '01911220001', 'password' => 'secret-password'])->assertOk()->json('data.token');
        $this->api('GET', 'me', [], $own)->assertOk()->assertJsonPath('data.opened_by', null);
    }

    public function test_what_staff_do_on_storx_is_recorded_under_their_name_and_stops_when_they_are_switched_off(): void
    {
        $this->storx();
        $login = $this->api('POST', 'staff-entry', ['token' => Str::afterLast($this->link(), '/')])->json('data.token');

        // Anything the services record during a panel request made with that login.
        $this->app['router']->get('/api/v1/reseller/_record-probe', function (): array {
            app(AuditLogService::class)->record('reseller.store_edited', Customer::withoutGlobalScopes()->firstOrFail());

            return ['ok' => true];
        })->middleware(['api', ResolveCompanyFromApiKey::class.':'.CompanyApiKey::SCOPE_RESELLER_PORTAL, AuthenticateResellerPortal::class]);
        $this->api('GET', '_record-probe', [], $login)->assertOk();
        $this->assertSame($this->staff->id, (int) AuditLog::query()->withoutGlobalScopes()->where('action', 'reseller.store_edited')->sole()->user_id);

        User::factory()->create(['role' => 'super_admin', 'is_active' => true]); // the last Super Admin can not be switched off
        $this->staff->forceFill(['is_active' => false])->save();
        $this->api('GET', 'me', [], $login)->assertUnauthorized();
    }

    public function test_a_token_of_another_company_or_an_applicant_does_not_open_the_panel(): void
    {
        $this->storx();
        $other = Company::query()->create([
            'name' => 'Other Co', 'slug' => 'other-co', 'domain' => 'other-co.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'OTC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        [, $otherKey] = CompanyApiKey::generate($other, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
        $token = Str::afterLast($this->link(), '/');
        $this->json('POST', '/api/v1/reseller/staff-entry', ['token' => $token], ['Authorization' => 'Bearer '.$otherKey])->assertStatus(422);

        app(CompanyContext::class)->set($this->company);
        $applicant = $this->makeReseller('01911220002', 'pending');
        $this->api('POST', 'staff-entry', ['token' => Str::afterLast($this->link($applicant), '/')])->assertForbidden()->assertJsonPath('error', 'application_pending');
    }

    private function storx(): void
    {
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
    }

    private function link(?Customer $reseller = null): string
    {
        app(CompanyContext::class)->set($this->company);

        return (string) app(ResellerStaffEntryService::class)->issue($reseller ?? $this->reseller, $this->staff);
    }

    private function api(string $method, string $path, array $body = [], ?string $login = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter(['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $login]));
    }

    private function makeReseller(string $phone, string $status = 'approved'): Customer
    {
        $customer = new Customer(['name' => 'Reseller '.$phone, 'phone' => $phone, 'is_active' => true, 'reseller_status' => $status, 'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop']);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer->fresh();
    }
}
