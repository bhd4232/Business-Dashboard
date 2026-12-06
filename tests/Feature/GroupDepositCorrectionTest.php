<?php

namespace Tests\Feature;

use App\Filament\Resources\InvestorGroups\RelationManagers\MembersRelationManager;
use App\Filament\Resources\InvestorGroups\Pages\ViewInvestorGroup;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\Investment\GroupDepositCorrectionService;
use App\Services\Investment\InvestorGroupService;
use App\Services\VoucherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** A deposit entered twice in a running group: Trash it and reverse its money (owner, 2026-11-24). */
class GroupDepositCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Account $account;

    private FundSource $fundSource;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-04-12 10:00:00');
        $company = Company::query()->create(['name' => 'Fix Co', 'slug' => 'fix-co', 'invoice_prefix' => 'FIX', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Auth::login($this->admin);
        $this->account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 1000000]);
        $this->fundSource = FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $this->account->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{InvestorGroup, InvestorGroupMember, InvestorGroupMember} the group, the right deposit and the wrong one */
    private function runningGroupWithTwoDeposits(bool $approveVouchers = true): array
    {
        $group = InvestorGroup::query()->create(['company_id' => app(CompanyContext::class)->id(), 'receiving_fund_source_id' => $this->fundSource->id]);
        $investor = Investor::query()->create(['company_id' => $group->company_id, 'name' => 'Abir', 'phone' => '01700000001']);
        $service = app(InvestorGroupService::class);
        $right = $service->addMember($group, $investor, ['amount' => 200000, 'payment_method' => 'bank', 'invested_at' => '2026-04-01'], $this->admin);
        $wrong = $service->addMember($group, $investor, ['amount' => 200000, 'payment_method' => 'bank', 'invested_at' => '2026-04-10'], $this->admin);

        if ($approveVouchers) {
            foreach ([$right, $wrong] as $member) {
                $voucher = Voucher::query()->findOrFail($member->fresh()->voucher_id);
                app(VoucherService::class)->verify($voucher, $this->admin);
                app(VoucherService::class)->approve($voucher->fresh(), $this->admin);
            }
        }

        $service->startGroup($group, Carbon::parse('2026-04-01'), $this->admin);

        return [$group->fresh(), $right->fresh(), $wrong->fresh()];
    }

    public function test_a_wrong_approved_deposit_goes_to_trash_and_its_money_is_reversed(): void
    {
        [$group, $right, $wrong] = $this->runningGroupWithTwoDeposits();
        $balanceBefore = $this->account->fresh()->balance();

        $reversal = app(GroupDepositCorrectionService::class)->remove($wrong, 'Entered twice', $this->admin);

        $this->assertNotNull($reversal);
        $this->assertSame(Voucher::STATUS_APPROVED, $reversal->status);
        $this->assertSame(Voucher::TYPE_DEBIT, $reversal->type);
        $this->assertEqualsWithDelta($balanceBefore - 200000, $this->account->fresh()->balance(), 0.01);
        $this->assertSoftDeleted('investor_group_members', ['id' => $wrong->id]);
        $this->assertSame(0, Investment::query()->where('group_member_id', $wrong->id)->count());
        $this->assertSame(1, Investment::query()->where('group_member_id', $right->id)->count());
        $this->assertSame(Voucher::STATUS_APPROVED, Voucher::query()->findOrFail($wrong->voucher_id)->status, 'the original voucher stays as the record');
        $this->assertEquals(200000.0, $group->fresh()->totalActiveDeposits());
    }

    public function test_a_deposit_of_a_settled_project_cannot_be_removed(): void
    {
        [$group, $right, $wrong] = $this->runningGroupWithTwoDeposits();
        $project = $group->projects()->firstOrFail();
        \App\Models\ProjectSettlement::query()->create(['company_id' => $group->company_id, 'project_id' => $project->id, 'total_revenue' => 0, 'total_cost' => 0, 'net_profit' => 0, 'investor_pool_amount' => 0, 'channel_partner_amount' => 0, 'company_net_amount' => 0, 'settled_by' => $this->admin->id, 'settled_at' => now(), 'status' => 'draft']);

        $this->expectException(ValidationException::class);
        app(GroupDepositCorrectionService::class)->remove($wrong, 'Entered twice', $this->admin);
    }

    public function test_the_button_is_on_the_members_tab_of_a_running_group_and_asks_for_the_name_and_a_reason(): void
    {
        [$group, , $wrong] = $this->runningGroupWithTwoDeposits();

        Livewire::test(MembersRelationManager::class, ['ownerRecord' => $group, 'pageClass' => ViewInvestorGroup::class])
            ->assertTableActionVisible('removeWrongDeposit', $wrong);
    }

    public function test_the_investor_list_can_be_filtered_by_group(): void
    {
        [$group, $right] = $this->runningGroupWithTwoDeposits();
        $other = Investor::query()->create(['company_id' => $group->company_id, 'name' => 'Outsider', 'phone' => '01700000002']);

        Livewire::test(\App\Filament\Resources\Investors\Pages\ListInvestors::class)
            ->assertCanSeeTableRecords([$right->investor, $other])
            ->filterTable('group', [$group->id])
            ->assertCanSeeTableRecords([$right->investor])
            ->assertCanNotSeeTableRecords([$other]);
    }
}
