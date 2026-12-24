<?php

namespace Tests\Feature;

use App\Filament\Pages\ResellerSettings;
use App\Filament\Reseller\Pages\Dashboard;
use App\Filament\Reseller\Pages\ReferralTeam;
use App\Filament\Resources\ResellerTeamApplications\Pages\ListResellerTeamApplications;
use App\Filament\Resources\ResellerTeamApplications\ResellerTeamApplicationResource;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerTeamApplication;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ResellerStaffAlertService;
use App\Services\ResellerTeamLeaderService;
use App\Support\ResellerBuyingRate;
use App\Support\ResellerStaffPreview;
use App\Support\ResellerTerms;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** Becoming a team leader: 50 delivered orders, the rules read and accepted, staff's yes (plan §5). */
class ResellerTeamLeaderApplicationTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected Customer $candidate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->buildTeam();
        $this->candidate = $this->makeReseller('Candidate Kamal', '01711000010');
    }

    public function test_the_reseller_needs_the_companys_number_of_own_delivered_orders(): void
    {
        $this->delivered($this->candidate, 49);
        // Not delivered, taken back, cancelled, or a team member's: none of these count.
        $this->delivered($this->candidate, 1, ['delivery_status' => CourierBooking::STATUS_IN_TRANSIT, 'status' => Order::STATUS_PROCESSING]);
        $this->delivered($this->candidate, 1, ['status' => Order::STATUS_RETURNED]);
        $this->delivered($this->candidate, 1, ['status' => Order::STATUS_CANCELLED]);
        $this->delivered($this->makeReseller('Child Chaya', '01711000011', ['referred_by_customer_id' => $this->candidate->getKey()]), 3);

        $leaders = app(ResellerTeamLeaderService::class);
        $this->assertSame(49, $leaders->delivered($this->candidate));
        $this->assertSame('counting', $leaders->stage($this->candidate));
        $this->asPortal($this->candidate);
        Livewire::test(ReferralTeam::class)->assertSee('49 / 50')->assertActionHidden('apply');
        $this->assertRefused(fn () => $leaders->apply($this->candidate, true, 1));

        $this->delivered($this->candidate, 1);
        $this->assertSame('ready', $leaders->stage($this->candidate));
        Livewire::test(ReferralTeam::class)->assertSee('50 / 50')->assertActionVisible('apply');
    }

    public function test_the_rules_have_to_be_accepted_and_are_kept_with_the_application(): void
    {
        $this->delivered($this->candidate, 50);
        $manager = $this->asStaff();
        $this->asPortal($this->candidate);

        Livewire::test(ReferralTeam::class)
            ->mountAction('apply')
            ->assertMountedActionModalSee(__('There is one level only: you get nothing from resellers that your members bring in.'))
            ->setActionData(['accepted' => false])->callMountedAction()->assertHasActionErrors(['accepted']);
        $this->assertSame(0, ResellerTeamApplication::query()->count());

        Livewire::test(ReferralTeam::class)->callAction('apply', ['accepted' => true])->assertHasNoActionErrors();
        $application = ResellerTeamApplication::query()->sole();
        $this->assertSame(['pending', 50, 1], [$application->status, $application->delivered_orders, $application->rules_version]);
        $this->assertStringContainsString('10%', $application->rules_text);
        $this->assertCount(1, $manager->fresh()->notifications()->withoutGlobalScopes()->get()->where('data.alert_kind', ResellerStaffAlertService::KIND_LEADER_APPLIED));

        // One application at a time.
        Livewire::test(ReferralTeam::class)->assertSee(__('Your application is being reviewed. The store will let you know.'))->assertActionHidden('apply');
        $this->assertRefused(fn () => app(ResellerTeamLeaderService::class)->apply($this->candidate, true, 1));
    }

    public function test_rules_that_changed_meanwhile_have_to_be_read_again(): void
    {
        $this->delivered($this->candidate, 50);
        $this->settings(['reseller_team_rules' => 'New rules', 'reseller_team_rules_version' => 2]);

        $this->assertRefused(fn () => app(ResellerTeamLeaderService::class)->apply($this->candidate->fresh(), true, 1));
        $application = app(ResellerTeamLeaderService::class)->apply($this->candidate->fresh(), true, 2);
        $this->assertSame(['New rules', 2], [$application->rules_text, $application->rules_version]);
    }

    public function test_staff_looking_at_the_portal_cannot_accept_the_rules_for_the_reseller(): void
    {
        $this->delivered($this->candidate, 50);
        $this->asPortal($this->candidate);
        session()->put(ResellerStaffPreview::SESSION_KEY, ['reseller_id' => $this->candidate->getKey(), 'staff_user_id' => 1, 'staff_name' => 'Staff']);

        Livewire::test(ReferralTeam::class)->callAction('apply', ['accepted' => true])->assertNotified(__('Only the reseller can accept these rules.'));
        $this->assertSame(0, ResellerTeamApplication::query()->count());
    }

    public function test_staff_approve_and_the_reseller_gets_a_code_that_never_changes(): void
    {
        $this->makeReseller('Taken', '01711000012', ['referral_code' => 'candidate-kamal']);
        $application = $this->applied($this->candidate);
        $this->asStaff();

        Livewire::test(ListResellerTeamApplications::class)
            ->assertCanSeeTableRecords([$application])
            ->callAction(TestAction::make('approve')->table($application))
            ->assertNotified(__('The reseller is a team leader now.'));

        $leader = $this->candidate->fresh();
        $this->assertTrue($leader->isTeamLeader());
        $this->assertSame('candidate-kamal-2', $leader->referral_code);
        $this->assertSame('approved', $application->fresh()->status);
        $this->assertNotNull($application->fresh()->decided_by);
        $this->assertSame(1, $leader->notifications()->withoutGlobalScopes()->count());

        // A new store address leaves the code as it was, and the same application is not decided twice.
        $leader->update(['reseller_slug' => 'kamal-new-shop']);
        $this->assertSame('candidate-kamal-2', $leader->fresh()->referral_code);
        $this->assertRefused(fn () => app(ResellerTeamLeaderService::class)->approve($application->fresh(), null));

        $this->asPortal($leader);
        Livewire::test(ReferralTeam::class)->assertSee('https://reseller.team.example.test/portal/join/candidate-kamal-2');
    }

    public function test_a_turned_down_reseller_reads_why_and_can_apply_again_after_the_wait(): void
    {
        $application = $this->applied($this->candidate);
        $this->asStaff();

        Livewire::test(ListResellerTeamApplications::class)
            ->callAction(TestAction::make('reject')->table($application), ['reason' => ''])->assertHasActionErrors(['reason']);
        Livewire::test(ListResellerTeamApplications::class)
            ->callAction(TestAction::make('reject')->table($application), ['reason' => 'Too many late payments'])->assertHasNoActionErrors();
        $this->assertSame('rejected', $application->fresh()->status);
        $this->assertFalse($this->candidate->fresh()->isTeamLeader());

        $this->asPortal($this->candidate);
        Livewire::test(ReferralTeam::class)->assertSee('Too many late payments')->assertActionHidden('apply');

        $this->travel(29)->days();
        $this->assertSame('waiting', app(ResellerTeamLeaderService::class)->stage($this->candidate));
        $this->travel(2)->days();
        $this->assertSame('ready', app(ResellerTeamLeaderService::class)->stage($this->candidate));
    }

    public function test_a_member_of_a_team_waits_until_the_company_has_set_what_a_leader_pays(): void
    {
        $application = $this->applied($this->member);
        $this->assertRefused(fn () => app(ResellerTeamLeaderService::class)->approve($application, null));
        $this->assertFalse($this->member->fresh()->isTeamLeader());

        // Asking alone changes no price; the approval does, to what the company set.
        $this->assertSame(10.0, ResellerBuyingRate::for($this->member->fresh())->teamPercent);
        $this->settings(['reseller_team_leader_own_premium' => 4]);
        app(ResellerTeamLeaderService::class)->approve($application->fresh(), null);
        $this->assertTrue($this->member->fresh()->isTeamLeader());
        $this->assertSame($this->leader->getKey(), (int) $this->member->fresh()->referred_by_customer_id);
        $this->assertSame(4.0, ResellerBuyingRate::for($this->member->fresh())->teamPercent);
    }

    public function test_with_the_program_off_there_is_no_page_and_nobody_can_apply(): void
    {
        $this->delivered($this->candidate, 50);
        $this->settings(['reseller_team_enabled' => false]);

        $this->asPortal($this->candidate);
        $this->assertFalse(ReferralTeam::canAccess());
        // The dashboard's team card follows the referral team page, not the staff logins page ("My team").
        $this->assertNull(Livewire::test(Dashboard::class)->instance()->teamCard());
        $this->assertRefused(fn () => app(ResellerTeamLeaderService::class)->apply($this->candidate->fresh(), true, 1));

        // Somebody who already leads a team still sees it, without a link to share.
        $this->asPortal($this->leader);
        $this->assertTrue(ReferralTeam::canAccess());
        Livewire::test(ReferralTeam::class)->assertDontSee('/portal/join/');
    }

    public function test_the_queue_needs_the_sales_permission(): void
    {
        $application = $this->applied($this->candidate);
        $this->asStaff('inventory_staff');
        $this->assertFalse(ResellerTeamApplicationResource::canViewAny());

        // Who may only look at sales sees the queue and decides nothing.
        $this->asStaff('accountant');
        Livewire::test(ListResellerTeamApplications::class)
            ->assertCanSeeTableRecords([$application])
            ->assertActionHidden(TestAction::make('approve')->table($application))
            ->assertActionHidden(TestAction::make('reject')->table($application));

        $this->asStaff();
        $this->assertTrue(ResellerTeamApplicationResource::canViewAny());
        $this->assertSame('1', ResellerTeamApplicationResource::getNavigationBadge());
        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_the_company_sets_the_program_in_reseller_settings_and_a_new_text_is_a_new_version(): void
    {
        $this->asStaff('super_admin');
        Livewire::test(ResellerSettings::class)
            ->fillForm(['reseller_team_enabled' => true, 'reseller_team_rate' => 7.5, 'reseller_team_min_delivered_orders' => 20, 'reseller_team_reapply_days' => 10, 'reseller_team_cookie_days' => 15, 'reseller_team_leader_own_premium' => 9])
            ->call('save')->assertHasFormErrors(['reseller_team_leader_own_premium'])
            ->fillForm(['reseller_team_leader_own_premium' => 0, 'reseller_team_rules' => ' Our rules '])
            ->call('save')->assertHasNoFormErrors();

        $setting = StorefrontSetting::query()->where('company_id', $this->company->getKey())->sole();
        $this->assertSame([true, 7.5, 20, 10, 15, 0.0, 'Our rules', 2], [
            (bool) $setting->reseller_team_enabled, (float) $setting->reseller_team_rate, (int) $setting->reseller_team_min_delivered_orders, (int) $setting->reseller_team_reapply_days,
            (int) $setting->reseller_team_cookie_days, (float) $setting->reseller_team_leader_own_premium, $setting->reseller_team_rules, (int) $setting->reseller_team_rules_version,
        ]);
        $this->assertNotNull($setting->reseller_team_leader_own_premium);

        Livewire::test(ResellerSettings::class)->fillForm(['reseller_team_leader_own_premium' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($setting->fresh()->reseller_team_leader_own_premium);
        $this->assertSame(2, (int) $setting->fresh()->reseller_team_rules_version);
    }

    public function test_the_standard_terms_can_be_put_into_the_settings_and_changed_there(): void
    {
        $this->asStaff('super_admin');
        $page = Livewire::test(ResellerSettings::class);

        // As the browser clicks it: the button leaves the page once its list is filled, so callAction() cannot follow it.
        foreach (['reseller_team_member_rules', 'reseller_guide_rules'] as $list) {
            $page->call('mountAction', $list.'_standard', [], ['schemaComponent' => 'form.'.$list.'Standard']);
        }

        $page->assertDontSee(__('Edit the standard terms'))->call('save')->assertHasNoFormErrors();

        $setting = StorefrontSetting::query()->where('company_id', $this->company->getKey())->sole();
        $this->assertSame(ResellerTerms::standardTeam(), $setting->resellerTeamMemberRules());
        $this->assertSame(ResellerTerms::standardReseller($this->company, $setting), $setting->resellerRules());
    }

    /** Delivered orders counted by the program, written directly: what they contain does not matter here. */
    protected function delivered(Customer $reseller, int $count, array $state = []): void
    {
        $order = $this->order($reseller, $this->product('Lamp', 200, resellers: [$reseller]));

        foreach (range(1, $count) as $number) {
            $copy = $number === 1 ? $order : tap($order->replicate(['order_number', 'public_token', 'tracking_token']), fn (Order $new) => $new->forceFill(['order_number' => 'T-'.$reseller->getKey().'-'.uniqid('', true)])->saveQuietly());
            Order::query()->whereKey($copy->getKey())->update($state + ['delivery_status' => CourierBooking::STATUS_DELIVERED, 'status' => Order::STATUS_COMPLETED]);
        }
    }

    protected function applied(Customer $reseller): ResellerTeamApplication
    {
        $this->settings(['reseller_team_min_delivered_orders' => 0]);

        return app(ResellerTeamLeaderService::class)->apply($reseller->fresh(), true, 1);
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

    protected function assertRefused(callable $attempt): void
    {
        try {
            $attempt();
            $this->fail('This should have been refused.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
