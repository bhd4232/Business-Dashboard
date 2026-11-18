<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The names the system creates for itself read in Bangla when the admin is on Bangla (owner request 2026-11-17),
 * while the database keeps the English name. A name an admin typed stays exactly as typed.
 */
class SystemNamesBanglaTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $company = Company::defaultCompany();
        app(CompanyContext::class)->set($company);

        return $company;
    }

    public function test_system_accounts_read_in_bangla_and_stay_english_in_the_database(): void
    {
        $company = $this->company();
        Account::ensureSystemAccountsForCompany($company);
        $account = Account::withoutGlobalScopes()->where('company_id', $company->getKey())->where('system_key', 'customer_due')->firstOrFail();

        app()->setLocale('bn');
        $this->assertSame('কাস্টমার বাকি', $account->name);
        $this->assertSame('Customer Due', $account->getRawOriginal('name'));

        app()->setLocale('en');
        $this->assertSame('Customer Due', Account::withoutGlobalScopes()->find($account->getKey())->name);
    }

    public function test_saving_with_the_translated_name_does_not_write_it_back(): void
    {
        $company = $this->company();
        Account::ensureSystemAccountsForCompany($company);
        $account = Account::withoutGlobalScopes()->where('company_id', $company->getKey())->where('system_key', 'inventory_value')->firstOrFail();

        app()->setLocale('bn');
        $account->name = $account->name;
        $this->assertFalse($account->isDirty('name'));
        $account->save();

        $this->assertSame('Inventory Value', $account->fresh()->getRawOriginal('name'));
    }

    public function test_a_name_an_admin_typed_is_never_translated(): void
    {
        $company = $this->company();
        $cash = Account::withoutGlobalScopes()->create(['company_id' => $company->getKey(), 'name' => 'Cash', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => true]);

        app()->setLocale('bn');
        $this->assertSame('Cash', $cash->fresh()->name);

        $warehouse = Warehouse::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->getKey(), 'code' => 'ZZ'], ['name' => 'Main Warehouse', 'is_default' => false, 'is_active' => true]);
        $this->assertSame('Main Warehouse', $warehouse->fresh()->name);
    }

    public function test_main_warehouse_and_built_in_roles_read_in_bangla(): void
    {
        $company = $this->company();
        $main = Warehouse::ensureMainFor($company);

        app()->setLocale('bn');
        $this->assertSame('প্রধান ওয়্যারহাউস', $main->fresh()->name);

        $role = UserRole::query()->where('slug', 'manager')->first() ?? UserRole::query()->create(['name' => 'Manager', 'slug' => 'manager', 'permissions' => [], 'is_active' => true]);
        $this->assertSame('ম্যানেজার', $role->fresh()->name);

        $custom = UserRole::query()->create(['name' => 'Manager', 'slug' => 'night-shift', 'permissions' => [], 'is_active' => true]);
        $this->assertSame('Manager', $custom->fresh()->name);

        app()->setLocale('en');
        $this->assertSame('Main Warehouse', $main->fresh()->name);
    }

    public function test_a_plucked_name_list_is_translated_too(): void
    {
        $company = $this->company();
        Warehouse::ensureMainFor($company);

        app()->setLocale('bn');

        $this->assertContains('প্রধান ওয়্যারহাউস', Warehouse::query()->where('company_id', $company->getKey())->pluck('name', 'id')->all());
    }
}
