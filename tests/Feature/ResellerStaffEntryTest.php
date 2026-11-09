<?php

namespace Tests\Feature;

use App\Filament\Resources\Resellers\Pages\ViewReseller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\ResellerStaffEntryService;
use App\Support\ResellerStaffPreview;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Owner request 2026-11-07: staff open the reseller portal as a reseller with one click, to set it up for them. */
class ResellerStaffEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    public function test_the_button_is_on_the_reseller_page_and_opens_a_new_tab(): void
    {
        [$company, $reseller] = $this->shop('entry-button.example.test');
        app(CompanyContext::class)->set($company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff);

        Livewire::test(ViewReseller::class, ['record' => $reseller->getKey()])
            ->assertActionVisible('portalOpen')
            ->assertActionHasUrl('portalOpen', route('reseller.portal-open', $reseller))
            ->assertActionShouldOpenUrlInNewTab('portalOpen');
    }

    public function test_the_route_sends_the_tab_to_the_portal_with_a_one_time_token(): void
    {
        [$company, $reseller] = $this->shop('entry-route.example.test');

        $response = $this->asStaff($company)->get(route('reseller.portal-open', $reseller));

        $response->assertRedirectContains('http://reseller.entry-route.example.test/portal/staff-entry/');
        $response->assertHeader('Cache-Control', 'no-store, private');
        $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'reseller.portal_staff_entry_issued')->firstOrFail();
        $this->assertSame($this->staff->id, (int) $log->user_id);
    }

    public function test_the_token_signs_staff_in_as_the_reseller_once_and_shows_the_banner(): void
    {
        [$company, $reseller] = $this->shop('entry-token.example.test');
        $token = $this->token($company, $reseller);

        $this->withServerVariables(['HTTP_HOST' => 'reseller.entry-token.example.test'])
            ->get('http://reseller.entry-token.example.test/portal/staff-entry/'.$token)
            ->assertRedirect()
            ->assertRedirectContains('/portal');
        $this->assertAuthenticatedAs($reseller, 'customer');
        $this->assertSame($this->staff->id, session(ResellerStaffPreview::SESSION_KEY)['staff_user_id']);

        // The same link a second time goes to sign-in, not into the account.
        Auth::guard('customer')->logout();
        $this->get('http://reseller.entry-token.example.test/portal/staff-entry/'.$token)->assertRedirectContains('/portal/login');
        $this->assertGuest('customer');
    }

    public function test_the_token_is_for_one_company_and_a_bad_one_goes_to_sign_in(): void
    {
        [$company, $reseller] = $this->shop('entry-a.example.test');
        [$other] = $this->shop('entry-b.example.test', 'Other Reseller', '01911110002');
        $token = $this->token($company, $reseller);

        $this->get('http://reseller.entry-b.example.test/portal/staff-entry/'.$token)->assertRedirectContains('/portal/login');
        $this->get('http://reseller.entry-b.example.test/portal/staff-entry/not-a-token')->assertRedirectContains('/portal/login');
        $this->assertGuest('customer');
    }

    public function test_staff_without_the_permission_or_from_another_company_cannot_open(): void
    {
        [$company, $reseller] = $this->shop('entry-guard.example.test');
        [$otherCompany] = $this->shop('entry-other.example.test', 'Other Reseller', '01911110003');
        $accountant = User::factory()->create(['role' => 'accountant', 'is_active' => true]);

        $this->assertFalse(app(ResellerStaffEntryService::class)->mayOpen($accountant, $reseller));
        $this->assertContains($this->asStaff($company, $accountant)->get(route('reseller.portal-open', $reseller))->status(), [403, 404]);
        $this->asStaff($otherCompany)->get(route('reseller.portal-open', $reseller))->assertNotFound();
        Auth::guard('web')->logout();
        $this->flushSession();
        $this->get(route('reseller.portal-open', $reseller))->assertRedirect(); // signed out: to login, never to the portal
    }

    public function test_what_staff_record_inside_the_portal_is_attributed_to_the_staff_member(): void
    {
        [$company, $reseller] = $this->shop('entry-audit.example.test');
        app(CompanyContext::class)->set($company);
        $this->actingAs($reseller, 'customer');
        Auth::shouldUse('customer');
        app('session.store')->put(ResellerStaffPreview::SESSION_KEY, ['reseller_id' => $reseller->getKey(), 'staff_user_id' => $this->staff->id, 'staff_name' => $this->staff->name]);

        app(AuditLogService::class)->record('reseller.store_edited', $reseller);

        $log = AuditLog::query()->withoutGlobalScopes()->where('action', 'reseller.store_edited')->firstOrFail();
        $this->assertSame($this->staff->id, (int) $log->user_id);
        $this->assertNull($log->actor_id);
        $this->assertTrue(app(ResellerStaffEntryService::class)->mayOpen($this->staff, $reseller));
    }

    private function shop(string $domain, string $name = 'Entry Reseller', string $phone = '01911110001'): array
    {
        $company = Company::query()->create([
            'name' => 'Entry '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false]);
        app(CompanyContext::class)->set($company);
        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => $name, 'phone' => $phone, 'reseller_status' => 'approved',
            'reseller_slug' => Str::slug($name.$domain), 'business_name' => $name, 'is_active' => true,
        ]);

        return [$company, $reseller];
    }

    private function asStaff(Company $company, ?User $user = null): static
    {
        return $this->actingAs($user ?? $this->staff)
            ->withSession(['current_company_id' => $company->getKey(), 'current_company_selection_explicit' => true]);
    }

    private function token(Company $company, Customer $reseller): string
    {
        app(CompanyContext::class)->set($company);

        return Str::afterLast((string) app(ResellerStaffEntryService::class)->issue($reseller, $this->staff), '/');
    }
}
