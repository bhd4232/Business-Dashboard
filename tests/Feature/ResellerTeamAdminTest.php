<?php

namespace Tests\Feature;

use App\Filament\Pages\ResellerSettings;
use App\Filament\Resources\Resellers\Pages\ListResellers;
use App\Filament\Resources\Resellers\Pages\ViewReseller;
use App\Filament\Resources\Resellers\RelationManagers\TeamMembersRelationManager;
use App\Filament\Resources\Resellers\RelationManagers\TeamSharesRelationManager;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Filament\Resources\ResellerTeamApplications\Pages\ListResellerTeamApplications;
use App\Filament\Resources\ResellerTeamApplications\ResellerTeamApplicationResource;
use App\Filament\Resources\ResellerTeamCommissions\Pages\ListResellerTeamCommissions;
use App\Filament\Resources\ResellerTeamCommissions\ResellerTeamCommissionResource;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ResellerPayoutAccount;
use App\Models\ResellerProduct;
use App\Models\ResellerTeamApplication;
use App\Models\ResellerTeamCommission;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ResellerCommissionService;
use App\Services\ResellerTeamImpactService;
use App\Services\ResellerTeamReviewService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** Staff's side of the team leader program: blocking, held money, who is in whose team, the ledger, the rate preview (plan §7, §9). */
class ResellerTeamAdminTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->buildTeam();
    }

    public function test_staff_block_a_leader_with_a_reason_and_take_them_back(): void
    {
        $order = $this->deliver($this->order($this->member, $this->product('Lamp', 200)));
        $this->asStaff();
        $page = fn () => Livewire::test(ViewReseller::class, ['record' => $this->leader->getKey()]);

        $page()->assertActionHidden('unblockLeader')->callAction('blockLeader', ['reason' => ''])->assertHasActionErrors(['reason']);
        $page()->callAction('blockLeader', ['reason' => 'Fake orders'])->assertNotified(__('The team leader is blocked. Their team share is on hold.'));
        $this->assertTrue($this->leader->fresh()->isBlockedLeader());
        $this->assertSame(20.0, (float) $order->teamCommission()->sole()->held_amount);
        $this->assertSame(0.0, app(ResellerCommissionService::class)->balances($this->leader->fresh())['available']);

        $page()->assertActionHidden('blockLeader')->assertSee('Fake orders')->callAction('unblockLeader', ['reason' => 'Checked, they are real']);
        $this->assertTrue($this->leader->fresh()->isTeamLeader());
        $this->assertSame(20.0, app(ResellerCommissionService::class)->balances($this->leader->fresh())['available']);
        $this->assertSame(['Fake orders', 'Checked, they are real'], AuditLog::query()
            ->whereIn('action', ['reseller_team_leader_blocked', 'reseller_team_leader_unblocked'])->orderBy('id')->get()->map(fn (AuditLog $log) => $log->new_values['reason'])->all());
    }

    public function test_only_staff_who_may_change_sales_can_block_or_decide(): void
    {
        $this->deliver($this->order($this->member, $this->product('Lamp', 200)));
        $viewer = $this->asStaff('accountant');
        $this->assertFalse($viewer->canPerformModelAbility('update', Customer::class));

        Livewire::test(ViewReseller::class, ['record' => $this->leader->getKey()])->assertActionHidden('blockLeader');
        $this->leader->forceFill(['team_leader_status' => Customer::LEADER_BLOCKED])->save();
        $row = ResellerTeamCommission::query()->sole();
        $row->update(['held_amount' => 20]);
        $this->shares()->assertTableActionHidden('releaseHeld', $row)->assertTableActionHidden('refuseHeld', $row);
    }

    public function test_held_money_is_decided_row_by_row_with_a_reason(): void
    {
        $lamp = $this->product('Lamp', 200);
        [$first, $second, $third] = [$this->deliver($this->order($this->member, $lamp)), $this->deliver($this->order($this->member, $lamp, 2)), $this->deliver($this->order($this->member, $lamp, 3))];
        $rows = collect([$first, $second, $third])->map(fn ($order) => $order->teamCommission()->sole());
        $this->asStaff();

        // Nothing is on hold while the leader is active.
        $this->shares()->assertTableActionHidden('releaseHeld', $rows[0]);
        Livewire::test(ViewReseller::class, ['record' => $this->leader->getKey()])->callAction('blockLeader', ['reason' => 'Check']);
        $this->leader = $this->leader->fresh();

        $this->shares()->callAction(TestAction::make('releaseHeld')->table($rows[0]), ['reason' => ''])->assertHasActionErrors(['reason']);
        $this->shares()->callAction(TestAction::make('releaseHeld')->table($rows[0]), ['reason' => 'Real buyer']);
        $this->shares()->callAction(TestAction::make('refuseHeld')->table($rows[1]), ['reason' => 'Made-up buyer']);

        $balances = app(ResellerCommissionService::class)->balances($this->leader->fresh());
        $this->assertSame([20.0, 'released'], [$balances['available'], $rows[0]->fresh()->hold_decision]);
        $this->assertSame(['forfeited', 40.0], [$rows[1]->fresh()->state(), (float) $rows[1]->fresh()->forfeited_amount]);
        $this->assertSame('held', $rows[2]->fresh()->state());

        // The rest in one go; a row that is no longer on hold is left alone.
        $this->shares()->selectTableRecords($rows->map->getKey()->all())
            ->callAction(TestAction::make('refuseSelected')->table()->bulk(), ['reason' => 'No appeal'])
            ->assertNotified(__(':count shares will not be paid.', ['count' => 1]));
        $this->assertSame('payable', $rows[0]->fresh()->state());
        $this->assertSame(20.0, app(ResellerCommissionService::class)->balances($this->leader->fresh())['available']);
    }

    public function test_the_reseller_page_shows_the_leader_and_the_team_but_nothing_to_change_them(): void
    {
        $this->deliver($this->order($this->member, $this->product('Lamp', 200), 2));
        $this->asStaff();

        Livewire::test(ViewReseller::class, ['record' => $this->member->getKey()])->assertSee(__('In the team of'))->assertSee('Leader Lima');
        Livewire::test(ViewReseller::class, ['record' => $this->leader->getKey()])->assertSee('lima-shop')->assertSee('৳ 40');
        $this->members()->assertCanSeeTableRecords([$this->member])->assertSee('৳ 440')->assertSee('৳ 40');
        $this->assertTrue(TeamMembersRelationManager::canViewForRecord($this->leader, ViewReseller::class));
        $this->assertFalse(TeamMembersRelationManager::canViewForRecord($this->member, ViewReseller::class));
        $this->assertFalse(TeamSharesRelationManager::canViewForRecord($this->member, ViewReseller::class));

        Livewire::test(ListResellers::class)
            ->assertTableColumnVisible('referrer.name')->assertTableColumnStateSet('referrer.name', 'Leader Lima', $this->member)
            ->assertTableColumnStateSet('team_members_count', 1, $this->leader)->assertTableColumnStateSet('team_members_count', null, $this->member)
            ->filterTable('team', 'leaders')->assertCanSeeTableRecords([$this->leader])->assertCanNotSeeTableRecords([$this->member])
            ->filterTable('team', 'members')->assertCanSeeTableRecords([$this->member])->assertCanNotSeeTableRecords([$this->leader]);
    }

    public function test_without_the_program_staff_see_no_trace_of_it(): void
    {
        $this->settings(['reseller_team_enabled' => false]);
        $this->member->newQuery()->whereKey($this->member->getKey())->update(['referred_by_customer_id' => null]);
        $this->asStaff();

        $this->assertFalse(ResellerTeamCommissionResource::shouldRegisterNavigation());
        $this->assertFalse(ResellerTeamApplicationResource::shouldRegisterNavigation());
        Livewire::test(ListResellers::class)->assertTableColumnHidden('referrer.name')->assertTableColumnHidden('team_members_count');
        Livewire::test(ViewReseller::class, ['record' => $this->member->getKey()])->assertDontSee(__('In the team of'));

        $this->settings(['reseller_team_enabled' => true]);
        $this->assertTrue(ResellerTeamCommissionResource::shouldRegisterNavigation());
        $this->assertTrue(ResellerTeamApplicationResource::shouldRegisterNavigation());
    }

    public function test_the_ledger_is_read_only_with_filters_totals_and_a_file(): void
    {
        $lamp = $this->product('Lamp', 200);
        $paid = $this->deliver($this->order($this->member, $lamp))->teamCommission()->sole();
        $running = $this->order($this->member, $lamp, 2)->teamCommission()->sole();
        $gone = $this->order($this->member, $lamp, 5);
        $gone->update(['status' => 'cancelled']);
        $gone = $gone->teamCommission()->sole();
        $this->asStaff();

        $this->assertFalse(ResellerTeamCommissionResource::canCreate());
        $page = fn () => Livewire::test(ListResellerTeamCommissions::class);
        $page()->assertCanSeeTableRecords([$paid, $running, $gone])
            ->assertTableColumnSummarySet('amount', 'sum', 60)
            ->assertTableColumnSummarySet('company_amount', 'sum', 600);
        $page()->filterTable('state', 'payable')->assertCanSeeTableRecords([$paid])->assertCanNotSeeTableRecords([$running, $gone]);
        $page()->filterTable('leader_id', $this->leader->getKey())->assertCanSeeTableRecords([$paid, $running]);
        $page()->filterTable('period', ['from' => now()->addDay()->toDateString()])->assertCanNotSeeTableRecords([$paid, $running, $gone]);

        $file = $page()->filterTable('state', 'payable')->callAction('csv')->assertFileDownloaded();
        $content = base64_decode($file->effects['download']['content']);
        $this->assertStringContainsString('"Leader Lima","Member Mitu",220.00,200.00,20.00,0.00', $content);
        $this->assertStringNotContainsString('440.00', $content);
    }

    public function test_the_ledger_is_closed_to_staff_without_sales_and_to_other_companies(): void
    {
        $row = $this->deliver($this->order($this->member, $this->product('Lamp', 200)))->teamCommission()->sole();
        $this->asStaff('inventory_staff');
        $this->assertFalse(ResellerTeamCommissionResource::canViewAny());

        $this->buildTeam('other.example.test');
        $this->asStaff();
        Livewire::test(ListResellerTeamCommissions::class)->assertCanNotSeeTableRecords([$row]);
    }

    public function test_a_leader_with_a_team_cannot_be_deleted_for_good(): void
    {
        $this->asStaff('super_admin');
        $alone = $this->makeReseller('Alone Leader', '01711000031', ['team_leader_status' => Customer::LEADER_APPROVED, 'referral_code' => 'alone']);

        foreach ([$this->leader, $alone, $this->member] as $reseller) {
            $reseller->delete();
        }

        $this->assertFalse(ResellerResource::canForceDelete($this->leader->fresh()));
        $this->assertTrue(ResellerResource::canForceDelete($alone->fresh()));
        $this->assertTrue(ResellerResource::canForceDelete($this->member->fresh()));
        $this->assertTrue(ResellerResource::canRestore($this->leader->fresh()));
    }

    public function test_signs_that_two_resellers_may_be_one_person_are_shown_and_decide_nothing(): void
    {
        $signs = app(ResellerTeamReviewService::class);
        $this->leader->update(['address' => 'House 12, Road 5, Mirpur-10, Dhaka']);
        $this->member->update(['address' => 'house 12 road 5 mirpur 10 dhaka']);
        $this->account($this->leader, '01711-222333 (Personal)');
        $this->account($this->member, '+8801711222333');
        $this->member->forceFill(['referral_ip_hash' => 'same-place'])->save();
        $application = $this->application($this->leader, 'same-place');
        $stranger = $this->makeReseller('Stranger Shathi', '01711000032', ['address' => 'Dhaka']);
        $this->makeReseller('Other Dhaka', '01711000033', ['address' => 'Dhaka']);

        $this->assertSame(['account' => ['Leader Lima'], 'address' => ['Leader Lima'], 'internet' => ['Leader Lima']], $signs->signs($this->member->fresh()));
        $this->assertSame([], $signs->signs($stranger));

        $this->asStaff();
        Livewire::test(ViewReseller::class, ['record' => $this->member->getKey()])->assertSee(__('Same withdrawal account'));
        Livewire::test(ListResellerTeamApplications::class)
            ->assertActionVisible(TestAction::make('signs')->table($application))
            ->mountAction(TestAction::make('signs')->table($application))
            ->assertMountedActionModalSee([__('Same address'), 'Member Mitu']);
        $application->update(['status' => ResellerTeamApplication::STATUS_APPROVED]);
        Livewire::test(ListResellerTeamApplications::class)->assertActionHidden(TestAction::make('signs')->table($application));
        $this->assertArrayNotHasKey('referral_ip_hash', $this->member->fresh()->toArray());
        $this->assertArrayNotHasKey('ip_hash', $application->fresh()->toArray());
    }

    public function test_the_rate_preview_uses_the_typed_rate_and_writes_nothing(): void
    {
        $lamp = $this->product('Lamp', 200);
        $this->deliver($this->order($this->makeReseller('Plain Pia', '01711000034', []), $this->catalog($lamp, '01711000034'), 2, 230));
        $this->deliver($this->order($this->member, $lamp, 1, 1000));
        $impact = app(ResellerTeamImpactService::class);

        $this->assertSame([['name' => 'Lamp', 'company' => 200.0, 'team' => 240.0, 'share' => 40.0]], $impact->products($this->company, 20));
        // 3 lamps at the company's 200: 20% more is 40 each; two were sold at 230, under a team price of 240.
        $this->assertEquals(['orders' => 2, 'cost' => 600, 'added' => 120, 'lines' => 2, 'below' => 1], $impact->lastDays($this->company, 20));
        $this->assertEquals(['orders' => 2, 'cost' => 600, 'added' => 0, 'lines' => 2, 'below' => 0], $impact->lastDays($this->company, 0));

        $this->asStaff('super_admin');
        $before = ResellerTeamCommission::query()->get()->toArray();
        Livewire::test(ResellerSettings::class)
            ->fillForm(['reseller_team_rate' => 20])
            ->mountAction(TestAction::make('teamEffect')->schemaComponent('teamEffect', schema: 'form'))
            ->assertMountedActionModalSee(['Lamp', '৳ 240', '৳ 120']);
        $this->assertSame($before, ResellerTeamCommission::query()->get()->toArray());
        $this->assertSame(10.0, (float) $this->company->storefrontSetting()->sole()->reseller_team_rate);
    }

    protected function shares()
    {
        return Livewire::test(TeamSharesRelationManager::class, ['ownerRecord' => $this->leader->fresh(), 'pageClass' => ViewReseller::class]);
    }

    protected function members()
    {
        return Livewire::test(TeamMembersRelationManager::class, ['ownerRecord' => $this->leader->fresh(), 'pageClass' => ViewReseller::class]);
    }

    protected function account(Customer $reseller, string $details): void
    {
        ResellerPayoutAccount::query()->create(['company_id' => $this->company->getKey(), 'customer_id' => $reseller->getKey(), 'method' => 'bkash', 'account_details' => $details]);
    }

    protected function application(Customer $reseller, ?string $ipHash = null): ResellerTeamApplication
    {
        return ResellerTeamApplication::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $reseller->getKey(), 'delivered_orders' => 50,
            'rules_version' => 1, 'rules_text' => 'Rules', 'ip_hash' => $ipHash, 'status' => ResellerTeamApplication::STATUS_PENDING,
        ]);
    }

    /** Puts the product in one more reseller's store. */
    protected function catalog($product, string $phone)
    {
        ResellerProduct::query()->create(['customer_id' => Customer::query()->where('phone', $phone)->sole()->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        return $product;
    }

    protected function asStaff(string $role = 'manager'): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey()]);
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        return $user;
    }
}
