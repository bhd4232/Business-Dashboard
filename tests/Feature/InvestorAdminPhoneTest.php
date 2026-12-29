<?php

namespace Tests\Feature;

use App\Filament\Resources\InvestorGroups\Pages\ListInvestorGroups;
use App\Filament\Resources\InvestorGroups\Pages\ViewInvestorGroup;
use App\Filament\Resources\Investors\Pages\ListInvestors;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorGroupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The investor screens show money, dates and counts in the admin's language. */
class InvestorAdminPhoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_cards_and_facts_use_bangla_numbers_and_dates(): void
    {
        Carbon::setTestNow('2026-07-29 10:00:00');
        $company = Company::query()->create(['name' => 'Screen Co', 'slug' => 'screen-co', 'invoice_prefix' => 'SCR', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin);
        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 1000000]);
        FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $account->id]);
        $group = InvestorGroup::query()->create(['company_id' => $company->id]);
        app(InvestorGroupService::class)->addMember($group, Investor::query()->create(['company_id' => $company->id, 'name' => 'Member', 'phone' => '01712345678']), ['amount' => 200000, 'payment_method' => 'bank', 'invested_at' => '2026-07-29'], $admin);
        app(InvestorGroupService::class)->startGroup($group, now(), $admin);
        app()->setLocale('bn');

        Livewire::test(ListInvestorGroups::class)
            ->assertSee('৳ ২,০০,০০০')
            ->assertSee('২৯ জুলাই ২০২৬')
            ->assertDontSee('29 Jul 2026');

        Livewire::test(ViewInvestorGroup::class, ['record' => $group->getKey()])
            ->assertSee('৪০% / ১০% / ৫০%')
            ->assertDontSee('40.00%');

        Livewire::test(ListInvestors::class)
            ->assertSee('৳ ২,০০,০০০')
            ->assertSee('01712345678');

        Carbon::setTestNow();
    }
}
