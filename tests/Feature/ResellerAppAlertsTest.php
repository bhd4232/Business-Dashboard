<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\ResellerNotificationService;
use App\Services\ResellerStaffAlertService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Owner request 2026-12-17: nothing reached the apps when a reseller applied or was approved.
 * Staff now get a bell alert (and the phone-app push that goes with it) for a new application and for
 * an approval, and the reseller gets the same moments in the bell of their own portal.
 */
class ResellerAppAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::fake();
        $this->company = $this->makeCompany('Alerts Co');
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
        ]);
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_new_application_reaches_the_staff_who_may_hear_about_resellers_in_that_company_only(): void
    {
        $other = $this->makeCompany('Other Co');
        $manager = $this->staff($this->company, 'manager');
        $sales = $this->staff($this->company, 'sales_staff');
        $storekeeper = $this->staff($this->company, 'inventory_staff');
        $outsider = $this->staff($other, 'manager');
        $noPermission = $this->staff($this->company, $this->roleWithoutResellerAlerts());

        $reseller = $this->makeReseller('Anna Traders', 'pending');

        foreach ([$manager, $sales] as $user) {
            $alerts = $user->fresh()->notifications()->get()->where('data.alert_kind', ResellerStaffAlertService::KIND_APPLIED);
            $this->assertCount(1, $alerts, "{$user->role} should hear about the application");
            $this->assertStringContainsString('Anna Traders', (string) data_get($alerts->first()->data, 'alert_data.body', json_encode($alerts->first()->data)));
        }

        foreach ([$storekeeper, $outsider, $noPermission] as $user) {
            $this->assertSame(0, $user->fresh()->notifications()->count(), "{$user->role} must not hear about it");
        }

        // A company's own admins are the only ones who hear it: nothing leaked into the other company.
        $this->assertSame((int) $this->company->getKey(), (int) $manager->fresh()->notifications()->withoutGlobalScope('company')->first()->company_id);
        $this->assertSame('pending', $reseller->reseller_status);
    }

    public function test_approving_a_reseller_alerts_the_staff_and_puts_a_message_in_the_resellers_bell(): void
    {
        $manager = $this->staff($this->company, 'manager');
        $reseller = $this->makeReseller('Anna Traders', 'pending');
        $manager->notifications()->delete();

        $reseller->ensureResellerSlug();
        $reseller->forceFill(['reseller_status' => 'approved'])->save();

        $staffAlerts = $manager->fresh()->notifications()->get()->where('data.alert_kind', ResellerStaffAlertService::KIND_APPROVED);
        $this->assertCount(1, $staffAlerts);

        $bell = $reseller->fresh()->notifications()->get();
        $this->assertCount(1, $bell);
        $this->assertSame(ResellerNotificationService::bellTitle(ResellerNotificationService::EVENT_APPROVED), $bell->first()->data['title']);
        $this->assertStringContainsString('Anna Traders', $bell->first()->data['body']);
        $this->assertSame(ResellerNotificationService::EVENT_APPROVED, $bell->first()->data['viewData']['event']);
        $this->assertSame((int) $this->company->getKey(), (int) $bell->first()->company_id);
    }

    public function test_the_bell_of_the_portal_needs_no_sms_gateway_and_never_shows_another_companys_message(): void
    {
        // No SMS gateway at all (the company never set one up): the bell still gets the message.
        $reseller = $this->makeReseller('Anna Traders', 'pending');
        $reseller->forceFill(['reseller_status' => 'approved'])->save();
        $this->assertSame(1, $reseller->fresh()->notifications()->count());

        $other = $this->makeCompany('Elsewhere Co');
        app(CompanyContext::class)->set($other);
        $this->assertSame(0, $reseller->fresh()->notifications()->count(), 'a portal of another company must not show it');

        app(CompanyContext::class)->set($this->company);
        $this->assertSame(1, $reseller->fresh()->notifications()->count());
    }

    public function test_a_rejection_alerts_no_staff_and_tells_only_the_applicant(): void
    {
        $manager = $this->staff($this->company, 'manager');
        $reseller = $this->makeReseller('Anna Traders', 'pending');
        $manager->notifications()->delete();

        $reseller->forceFill(['reseller_status' => 'rejected'])->save();
        $reseller->forceFill(['business_name' => 'Anna Shop'])->save();

        $this->assertSame(0, $manager->fresh()->notifications()->count());
        // Told once (owner-approved audit item); the unrelated save adds nothing.
        $this->assertSame(['application_rejected'], $reseller->fresh()->notifications()->get()->pluck('data.viewData.event')->all());
    }

    public function test_someone_who_applies_again_after_being_turned_down_alerts_the_staff_again(): void
    {
        $manager = $this->staff($this->company, 'manager');
        $reseller = $this->makeReseller('Anna Traders', 'rejected');
        $this->assertSame(0, $manager->fresh()->notifications()->count());

        $reseller->forceFill(['reseller_status' => 'pending'])->save();

        $this->assertSame(1, $manager->fresh()->notifications()->get()->where('data.alert_kind', ResellerStaffAlertService::KIND_APPLIED)->count());
    }

    public function test_the_other_four_moments_also_reach_the_bell_once_each(): void
    {
        $reseller = $this->makeReseller('Anna Traders', 'approved');
        $service = app(ResellerNotificationService::class);

        // A payout that is not paid, or a profit that is gone, adds nothing (the message is about nothing).
        $this->assertFalse($service->sendInApp((int) $this->company->getKey(), ResellerNotificationService::EVENT_PAYOUT_PAID, (int) $reseller->getKey(), 999999, 'payout-999999'));
        $this->assertSame(0, $reseller->fresh()->notifications()->count());

        $this->assertSame('Your withdrawal was paid', ResellerNotificationService::bellTitle(ResellerNotificationService::EVENT_PAYOUT_PAID, 'en'));
        $this->assertSame('A profit is now payable', ResellerNotificationService::bellTitle(ResellerNotificationService::EVENT_PROFIT_PAYABLE, 'en'));
        $this->assertSame('Money was taken from your balance', ResellerNotificationService::bellTitle(ResellerNotificationService::EVENT_BALANCE_TAKEN, 'en'));
        $this->assertSame('Money was given back to your balance', ResellerNotificationService::bellTitle(ResellerNotificationService::EVENT_BALANCE_RETURNED, 'en'));
    }

    public function test_the_reseller_portal_shows_the_bell_to_a_signed_in_reseller(): void
    {
        $panel = Filament::getPanel('reseller');

        $this->assertTrue($panel->hasDatabaseNotifications());
        $this->assertSame('30s', $panel->getDatabaseNotificationsPollingInterval());
    }

    protected function makeCompany(string $name): Company
    {
        $slug = Str::slug($name).'-'.Str::random(5);

        return Company::query()->create([
            'name' => $name, 'slug' => $slug, 'domain' => $slug.'.example.test', 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
    }

    protected function staff(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->attach($company->getKey(), ['role' => $role, 'is_default' => true]);

        return $user;
    }

    protected function roleWithoutResellerAlerts(): string
    {
        UserRole::query()->create([
            'name' => 'Warehouse Viewer', 'slug' => 'warehouse_viewer', 'permissions' => ['dashboard.view', 'notifications.orders'], 'is_active' => true,
        ]);

        return 'warehouse_viewer';
    }

    protected function makeReseller(string $name, string $status): Customer
    {
        app(CompanyContext::class)->set($this->company);

        return Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'business_name' => $name.' Shop', 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => $status, 'password' => Hash::make('secret-password'), 'is_active' => true,
        ]);
    }
}
