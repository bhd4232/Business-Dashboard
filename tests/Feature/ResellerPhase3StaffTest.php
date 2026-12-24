<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Coupons;
use App\Filament\Reseller\Pages\Customers;
use App\Filament\Reseller\Pages\Earnings;
use App\Filament\Reseller\Pages\Expenses;
use App\Filament\Reseller\Pages\IncompleteOrders;
use App\Filament\Reseller\Pages\MyStore;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Reseller\Pages\Team;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerStaff;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 3 staff logins: staff handle only their owner's orders, customers
 * and incomplete orders. Money, settings, coupons, expenses and staff
 * management stay owner-only, another reseller's data is never visible,
 * and deactivating a staff login ends access at once.
 */
class ResellerPhase3StaffTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    public function test_staff_access_is_owner_scoped_and_money_pages_are_blocked(): void
    {
        $this->company = $this->makeCompany();
        app(CompanyContext::class)->set($this->company);
        $ownerA = $this->makeReseller('a');
        $ownerB = $this->makeReseller('b');
        $staff = $this->makeStaff($ownerA, 'staff-a');

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($staff, 'customer');

        // Acts for owner A only, never owner B.
        $this->assertSame($ownerA->getKey(), $staff->actingReseller()?->getKey());
        $this->assertTrue($staff->isResellerStaff());
        $this->assertTrue($staff->canAccessPanel(Filament::getPanel('reseller')));

        // Order/customer work is allowed...
        $this->assertTrue(Orders::canAccess());
        $this->assertTrue(Customers::canAccess());
        $this->assertTrue(IncompleteOrders::canAccess());

        // ...money, settings and staff management are not.
        $this->assertFalse(Earnings::canAccess());
        $this->assertFalse(MyStore::canAccess());
        $this->assertFalse(Coupons::canAccess());
        $this->assertFalse(Expenses::canAccess());
        $this->assertFalse(Team::canAccess());

        // The owner sees the staff list; the other reseller does not.
        $this->actingAs($ownerA, 'customer');
        Livewire::test(Team::class)->assertOk()->assertSee('Staff staff-a');
        $this->actingAs($ownerB, 'customer');
        Livewire::test(Team::class)->assertOk()->assertDontSee('Staff staff-a');

        // Deactivating ends the login at once.
        ResellerStaff::query()->where('customer_id', $staff->getKey())->update(['is_active' => false]);
        $staff->refresh();
        $this->assertNull($staff->actingReseller());
        $this->assertFalse($staff->canAccessPanel(Filament::getPanel('reseller')));

        $this->actingAs($staff, 'customer');
        $this->assertFalse(Orders::canAccess());
    }

    protected function makeStaff(Customer $owner, string $tag): Customer
    {
        $staff = new Customer([
            'name' => 'Staff '.$tag,
            'phone' => '018'.random_int(10000000, 99999999),
            'reseller_status' => 'none',
            'is_active' => true,
        ]);
        $staff->company_id = $this->company->getKey();
        $staff->forceFill(['password' => Hash::make('staff-password')])->save();

        ResellerStaff::query()->create([
            'company_id' => $this->company->getKey(),
            'reseller_customer_id' => $owner->getKey(),
            'customer_id' => $staff->getKey(),
            'is_active' => true,
        ]);

        return $staff;
    }

    protected function makeCompany(): Company
    {
        return Company::query()->create([
            'name' => 'Phase3 Staff Co',
            'slug' => 'phase3-staff-'.Str::random(6),
            'domain' => 'phase3-staff-'.Str::random(6).'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'P3S',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();
    }

    protected function makeReseller(string $tag): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$tag,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag,
            'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }
}
