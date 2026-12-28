<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\CreateOrder;
use App\Filament\Reseller\Pages\Dashboard;
use App\Filament\Reseller\Pages\Earnings;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Reseller\Pages\Products;
use App\Filament\Reseller\Pages\Profile;
use App\Filament\Reseller\Pages\Statement;
use App\Filament\Reseller\Pages\ReferralTeam;
use App\Filament\Reseller\Pages\Withdrawals;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerReferralVisit;
use App\Models\ResellerTeamCommission;
use App\Services\ResellerTeamOverviewService;
use App\Services\ResellerTeamService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** "Referral team" in the portal, and who sees which price (plan §3.3 and §8). */
class ResellerTeamPortalTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->buildTeam();
    }

    public function test_the_leader_sees_the_link_the_way_in_the_members_and_the_share(): void
    {
        // 430 + 10% = 473: the leader's share of one piece is 43.
        $lamp = $this->product('Lamp', 430);
        $this->deliver($this->order($this->member, $lamp, 2));
        $this->order($this->member, $lamp, 1);
        $waiting = $this->makeReseller('Waiting Wasi', '01711000004', ['reseller_status' => 'pending', 'referred_by_customer_id' => $this->leader->getKey(), 'referred_at' => now()]);
        $this->makeReseller('Refused Rafi', '01711000006', ['reseller_status' => 'rejected', 'referred_by_customer_id' => $this->leader->getKey(), 'referred_at' => now()]);
        ResellerReferralVisit::query()->create(['company_id' => $this->company->getKey(), 'leader_id' => $this->leader->getKey(), 'ip_hash' => str_repeat('a', 64), 'browser' => 'Chrome / Android', 'visited_on' => now()->toDateString()]);

        $overview = app(ResellerTeamOverviewService::class);
        $this->assertSame(['clicks' => 1, 'applied' => 3, 'approved' => 1, 'selling' => 1], $overview->funnel($this->leader));
        $figures = $overview->figures($this->leader);
        $this->assertSame([1, 1, 946.0, 43.0, 86.0], [$figures['members'], $figures['active'], $figures['purchases_month'], $figures['pending'], $figures['earned']]);

        $rows = $overview->memberRows($this->leader)->keyBy('id');
        $this->assertSame([$waiting->getKey(), $this->member->getKey()], $rows->keys()->sortDesc()->values()->all());
        $this->assertSame([1, 946.0, 86.0], [$rows[$this->member->getKey()]['orders'], $rows[$this->member->getKey()]['purchases'], $rows[$this->member->getKey()]['share']]);

        $this->asPortal($this->leader);
        $page = Livewire::test(ReferralTeam::class)
            ->assertSee('https://reseller.team.example.test/portal/join/lima-shop')
            ->assertSee('Member Mitu')
            ->assertSee('Waiting Wasi')
            ->assertDontSee('Refused Rafi')
            ->assertCanSeeTableRecords(ResellerTeamCommission::query()->get());
        // Never a member's phone or their customer.
        $page->assertDontSee($this->member->phone)->assertDontSee('01877886233')->assertDontSee('Buyer');

        Livewire::test(ReferralTeam::class)->filterTable('state', 'payable')
            ->assertCanSeeTableRecords(ResellerTeamCommission::query()->where('status', 'payable')->get())
            ->assertCanNotSeeTableRecords(ResellerTeamCommission::query()->where('status', 'pending')->get());
        Livewire::test(Dashboard::class)->assertSeeHtml('data-reseller-team-card')->assertSee(__('My share, ready'));
        Livewire::test(Earnings::class)->assertSee(__('Referral team share'));
    }

    public function test_the_member_list_grows_step_by_step(): void
    {
        foreach (range(1, 22) as $number) {
            $this->makeReseller('Extra '.$number, '0181100'.str_pad((string) $number, 4, '0', STR_PAD_LEFT), ['referred_by_customer_id' => $this->leader->getKey(), 'referred_at' => now()]);
        }

        $this->asPortal($this->leader);
        Livewire::test(ReferralTeam::class)->assertDontSee('Member Mitu')->call('showMoreMembers')->assertSee('Member Mitu');
    }

    public function test_the_leader_sees_the_team_price_of_a_product_and_others_do_not(): void
    {
        $lamp = $this->product('Lamp', 430);

        $this->asPortal($this->leader);
        $details = Livewire::test(Products::class)->instance()->detailsFor($lamp);
        $this->assertSame(430.0, $details['cost']);
        $this->assertSame([['label' => '', 'price' => 473.0, 'share' => 43.0]], $details['teamRows']);

        $this->asPortal($this->member);
        $details = Livewire::test(Products::class)->instance()->detailsFor($lamp);
        $this->assertSame(473.0, $details['cost']);
        $this->assertSame([], $details['teamRows']);

        $this->asPortal($this->leader->forceFill(['team_leader_status' => Customer::LEADER_BLOCKED]));
        $this->leader->save();
        $this->asPortal($this->leader);
        $this->assertSame([], Livewire::test(Products::class)->instance()->detailsFor($lamp)['teamRows']);
    }

    public function test_a_blocked_leader_reads_why_and_has_no_link(): void
    {
        $this->deliver($this->order($this->member, $this->product('Lamp', 430)));
        app(ResellerTeamService::class)->block($this->leader, 'Promised fake income');

        $this->asPortal($this->leader);
        Livewire::test(ReferralTeam::class)
            ->assertSeeHtml('data-team-blocked')
            ->assertSee('Promised fake income')
            ->assertSee(__('On hold'))
            ->assertDontSee('/portal/join/');
        $this->assertSame(1, $this->leader->fresh()->notifications()->withoutGlobalScopes()->count());

        app(ResellerTeamService::class)->unblock($this->leader->fresh(), 'Cleared');
        $this->asPortal($this->leader);
        Livewire::test(ReferralTeam::class)->assertDontSeeHtml('data-team-blocked')->assertSee('/portal/join/lima-shop');
        $this->assertSame(2, $this->leader->fresh()->notifications()->withoutGlobalScopes()->count());
    }

    public function test_the_leader_hears_when_a_member_is_approved(): void
    {
        $waiting = $this->makeReseller('Waiting Wasi', '01711000004', ['reseller_status' => 'pending', 'referred_by_customer_id' => $this->leader->getKey(), 'referred_at' => now()]);
        $before = $this->leader->notifications()->withoutGlobalScopes()->count();

        $waiting->update(['reseller_status' => 'approved']);

        $bell = $this->leader->fresh()->notifications()->withoutGlobalScopes()->latest()->first();
        $this->assertSame($before + 1, $this->leader->notifications()->withoutGlobalScopes()->count());
        $this->assertStringContainsString('Waiting Wasi', json_encode($bell->data));
        $this->assertStringNotContainsString('01711000004', json_encode($bell->data));
    }

    public function test_no_portal_page_shows_a_member_the_companys_price(): void
    {
        $lamp = $this->product('Lamp', 437);
        $this->topUp($this->member, 5000);
        $this->deliver($this->order($this->member, $lamp, 1));
        $this->order($this->member, $lamp, 3, 1000, 'zero');
        $this->order($this->member, $lamp, 1, 1000, 'own');

        $this->asPortal($this->member);

        $texts = [];

        foreach ([Dashboard::class, Products::class, Orders::class, CreateOrder::class, Earnings::class, Statement::class, Withdrawals::class, Profile::class, ReferralTeam::class] as $page) {
            $texts[class_basename($page)] = strip_tags(Livewire::test($page)->html());
        }

        // Behind the buttons: product details, order details, the downloads and the bell.
        $texts['product details'] = strip_tags(view('filament.reseller.pages.partials.product-details', Livewire::test(Products::class)->instance()->detailsFor($lamp))->render());

        foreach (Order::query()->where('reseller_customer_id', $this->member->getKey())->get() as $order) {
            $texts['order '.$order->getKey()] = strip_tags(Livewire::test(Orders::class)->mountAction(TestAction::make('view')->table($order))->html());
        }

        foreach ([Earnings::class, Statement::class] as $page) {
            $texts[class_basename($page).' CSV'] = base64_decode((string) data_get(Livewire::test($page)->callAction('csv')->effects, 'download.content'));
            $this->assertNotSame('', $texts[class_basename($page).' CSV']);
        }

        $texts['bell'] = $this->member->notifications()->withoutGlobalScopes()->get()->pluck('data')->toJson();

        foreach ($texts as $where => $text) {
            // 437 is the company's price, 43.70 the leader's share, 1311 and 131.10 the same for three pieces.
            foreach (['437', '43.7', '1,311', '1311', '131.1', '10%'] as $secret) {
                $this->assertDoesNotMatchRegularExpression('/(?<![\d.,])'.preg_quote($secret, '/').'(?!\d)/', html_entity_decode($text), $where.' shows '.$secret);
            }
        }

        $this->assertStringContainsString('480.7', Livewire::test(Products::class)->html());
        Livewire::test(ReferralTeam::class)->assertSee(__('You are in the team of :store.', ['store' => 'Leader Lima Shop']));
    }
}
