<?php

namespace Tests\Feature\Api;

use App\Ims\Profit\ProposalService;
use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\MobileAppToken;
use App\Models\ProjectProfitReport;
use App\Models\ProjectSettlement;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\FirebaseHttpV1Sender;
use App\Support\FirebasePushResult;
use App\Services\MobileAppPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Settling a finished project from the IMS app (owner 2026-12-11): the web's
 * profit share report, "Share profit with investors" and "Settle finished
 * projects" on the same services, the web's permission, no other company's
 * projects, and the cycle-end news reaching the phone as a push.
 */
class MobileAppSettleApiTest extends TestCase
{
    use RefreshDatabase;

    private static int $prefix = 7000;

    private static int $phone = 3000;

    private const REPORT = [
        'machine_name' => 'Power bank',
        'purchase_items' => [['label' => 'Goods', 'amount' => '90000'], ['label' => 'Shipping', 'amount' => '10000'], ['label' => '', 'amount' => '']],
        'selling_amount' => '130000',
        'local_items' => [['label' => 'Transport', 'amount' => '5000']],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_finished_projects_are_listed_reported_and_shared(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $manager = $this->staffOf($alpha, 'manager');
        $token = $this->tokenFor($manager);
        $ended = $this->project($alpha, 'Ended trade', 'running', endedDaysAgo: 2);
        $this->project($alpha, 'Still running', 'running', endedDaysAgo: -10);
        $this->project($gamma, 'Hidden', 'running', endedDaysAgo: 2);

        $list = $this->getJson('/api/v1/app/office/settle', $this->bearer($token))->assertOk()->assertJsonPath('can_settle', true);
        $this->assertSame(['Ended trade'], array_column($list->json('items'), 'name'));
        $list->assertJsonPath('items.0.has_report', false)
            ->assertJsonPath('items.0.can_share', false)
            ->assertJsonPath('items.0.can_settle_many', false);

        // The figures while typing come from the server and nothing is saved.
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report/preview", self::REPORT, $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('figures.purchase_total', '100000.00')
            ->assertJsonPath('figures.net', '25000.00')
            ->assertJsonPath('figures.pool', '10000.00')
            ->assertJsonPath('figures.rate_per_lac', 10000);
        $this->assertSame(0, ProjectProfitReport::query()->withoutGlobalScopes()->count());

        // An amount whose details are not written yet: left out while typing, refused on saving.
        $halfTyped = [...self::REPORT, 'purchase_items' => [...self::REPORT['purchase_items'], ['label' => '', 'amount' => '999']]];
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report/preview", $halfTyped, $this->bearer($token))
            ->assertOk()->assertJsonPath('figures.purchase_total', '100000.00');
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", $halfTyped, $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Write the details of every line that has an amount.');
        $this->assertSame(0, ProjectProfitReport::query()->withoutGlobalScopes()->count());

        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", self::REPORT, $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Profit share report saved');
        $report = ProjectProfitReport::query()->withoutGlobalScopes()->sole();
        $this->assertCount(2, $report->purchase_items, 'a line without details is dropped, as on the web');

        $this->getJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('can_share', true)
            ->assertJsonPath('report.selling_amount', '130000.00')
            ->assertJsonPath('figures.rate_per_lac', 10000)
            ->assertJsonPath('lines.0.profit', '6000.00');

        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/share", ['settled_on' => now()->addDay()->toDateString()], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');

        $shared = $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/share", ['settled_on' => now()->toDateString()], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Profit shared with the investors');

        $settlement = ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($shared->json('settlement_id'));
        $this->assertSame('confirmed', $settlement->status);
        $this->assertSame('settled', $ended->fresh()->status);
        $this->assertSame(1, $settlement->payouts()->count());

        // Settled: gone from the list, and the report can no longer change.
        $this->assertSame([], $this->getJson('/api/v1/app/office/settle', $this->bearer($token))->json('items'));
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", self::REPORT, $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'This project is already settled, so its report cannot change.');
    }

    public function test_several_ready_projects_are_settled_as_drafts_or_confirmed(): void
    {
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));
        $first = $this->project($alpha, 'First', 'running', endedDaysAgo: 70);
        $second = $this->project($alpha, 'Second', 'closed', endedDaysAgo: 10);
        $noReport = $this->project($alpha, 'No report', 'closed', endedDaysAgo: 5);

        foreach ([$first, $second] as $project) {
            $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$project->id}/report", self::REPORT, $this->bearer($token))->assertOk();
        }

        $items = collect($this->getJson('/api/v1/app/office/settle', $this->bearer($token))->json('items'))->keyBy('name');
        $this->assertTrue($items['First']['can_settle_many']);
        $this->assertFalse($items['No report']['can_settle_many']);

        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/many", ['project_ids' => [], 'confirm' => false], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Choose at least one project.');

        $made = $this->postJson("/api/v1/app/office/settle/{$alpha->id}/many", ['project_ids' => [$first->id, $second->id, $noReport->id], 'confirm' => false], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', '2 pending settlements prepared');

        $settlements = ProjectSettlement::query()->withoutGlobalScopes()->whereIn('id', $made->json('settlement_ids'))->get();
        $this->assertSame(['draft', 'draft'], $settlements->pluck('status')->all());
        // Each is dated on the day its period ended, like the web's "Settle finished projects".
        $this->assertSame($first->end_date->toDateString(), $settlements->firstWhere('project_id', $first->id)->settled_at->toDateString());
        $this->assertNull(ProjectSettlement::query()->withoutGlobalScopes()->where('project_id', $noReport->id)->first());
    }

    public function test_the_confirm_page_shares_profit_from_the_report_as_corrected_there(): void
    {
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));
        $ended = $this->project($alpha, 'Ended trade', 'running', endedDaysAgo: 2);
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", self::REPORT, $this->bearer($token))->assertOk();
        $corrected = [...self::REPORT, 'selling_amount' => '150000', 'local_items' => [['label' => 'Transport', 'amount' => '10000']]];

        // While typing, each investor's profit comes with the figures.
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report/preview", $corrected, $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('figures.net', '40000.00')
            ->assertJsonPath('figures.rate_per_lac', 16000)
            ->assertJsonPath('lines.0.profit', '9600.00');

        // A wrong figure refuses the whole step: nothing saved, nothing settled.
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/share", [...$corrected, 'selling_amount' => '-1', 'settled_on' => now()->toDateString()], $this->bearer($token))
            ->assertStatus(422);
        $this->assertSame(0, ProjectSettlement::query()->withoutGlobalScopes()->count());

        $shared = $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/share", [...$corrected, 'settled_on' => now()->toDateString()], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Profit shared with the investors');

        $this->assertSame('150000.00', (string) ProjectProfitReport::query()->withoutGlobalScopes()->sole()->selling_amount);
        $settlement = ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($shared->json('settlement_id'));
        $this->assertSame('confirmed', $settlement->status);
        $this->assertSame(40000.0, (float) $settlement->net_profit);
        $this->assertSame(9600.0, (float) $settlement->payouts()->sum('profit_share_amount'));
    }

    public function test_a_draft_is_confirmed_from_the_report_as_corrected_on_the_confirm_page(): void
    {
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));
        $project = $this->project($alpha, 'Draft trade', 'closed', endedDaysAgo: 10);
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$project->id}/report", self::REPORT, $this->bearer($token))->assertOk();
        $made = $this->postJson("/api/v1/app/office/settle/{$alpha->id}/many", ['project_ids' => [$project->id], 'confirm' => false], $this->bearer($token))->assertOk();
        $draft = ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($made->json('settlement_ids.0'));
        $day = $draft->settled_at->toDateString();

        $this->getJson("/api/v1/app/office/settlements/{$alpha->id}/{$draft->id}", $this->bearer($token))
            ->assertOk()->assertJsonPath('project_id', $project->id)->assertJsonPath('can_confirm', true);

        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/settlements/{$draft->id}/confirm", self::REPORT, $this->bearer($accountant))->assertForbidden();

        $confirmed = $this->postJson("/api/v1/app/office/settle/{$alpha->id}/settlements/{$draft->id}/confirm", [...self::REPORT, 'selling_amount' => '150000'], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Settlement confirmed');

        $settlement = ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($confirmed->json('settlement_id'));
        $this->assertSame('confirmed', $settlement->status);
        $this->assertSame(45000.0, (float) $settlement->net_profit);
        $this->assertSame($day, $settlement->settled_at->toDateString(), 'the draft\'s date is kept');
        $this->assertSame(1, ProjectSettlement::query()->withoutGlobalScopes()->where('project_id', $project->id)->count());

        // A confirmed settlement is not reworked again.
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/settlements/{$settlement->id}/confirm", self::REPORT, $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Only a draft settlement can be confirmed.');
        $this->assertSame('150000.00', (string) $project->fresh()->profitReport->selling_amount);
    }

    public function test_the_account_form_makes_a_draft_that_is_shown_and_can_change_until_someone_is_paid(): void
    {
        // Owner 2026-12-15, on the phone as on the web: the account form (gross, then net) saves a
        // draft; "Show to the investors" publishes it; it can be changed until someone is paid.
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));
        $ended = $this->project($alpha, 'Ended trade', 'running', endedDaysAgo: 2);
        $url = "/api/v1/app/office/settle/{$alpha->id}/{$ended->id}";

        $this->getJson('/api/v1/app/office/settle', $this->bearer($token))->assertOk()->assertJsonPath('items.0.can_account', true);
        $this->getJson("{$url}/report", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('can_account', true)
            ->assertJsonPath('account', null)
            ->assertJsonPath('account_day', $ended->end_date->toDateString());

        // A day in the future or a wrong figure refuses the whole form: nothing saved.
        $this->postJson("{$url}/account", [...self::REPORT, 'settled_on' => now()->addDay()->toDateString()], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Choose the account date (today or earlier).');
        $this->postJson("{$url}/account", [...self::REPORT, 'selling_amount' => '-5', 'settled_on' => now()->toDateString()], $this->bearer($token))
            ->assertStatus(422);
        $this->assertSame(0, ProjectSettlement::query()->withoutGlobalScopes()->count());

        $made = $this->postJson("{$url}/account", [...self::REPORT, 'settled_on' => now()->subDay()->toDateString()], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('message', 'The account is saved. Check it, then show it to the investors.');
        $draft = ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($made->json('settlement_id'));
        $this->assertSame(25000.0, (float) $draft->net_profit);
        $this->assertSame(now()->subDay()->toDateString(), $draft->settled_at->toDateString());

        $this->getJson("/api/v1/app/office/settlements/{$alpha->id}/{$draft->id}", $this->bearer($token))
            ->assertOk()->assertJsonPath('can_confirm', true)->assertJsonPath('can_change_account', true);
        $this->getJson("{$url}/report", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('account.status', 'draft')
            ->assertJsonPath('account_day', now()->subDay()->toDateString());

        // Changing the draft replaces it: still one account, with the new figures.
        $changed = $this->postJson("{$url}/account", [...self::REPORT, 'selling_amount' => '150000', 'settled_on' => now()->toDateString()], $this->bearer($token))
            ->assertOk()->assertJsonPath('status', 'draft');
        $this->assertSame(1, ProjectSettlement::query()->withoutGlobalScopes()->where('project_id', $ended->id)->count());
        $this->assertSame(45000.0, (float) ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($changed->json('settlement_id'))->net_profit);

        $this->postJson("/api/v1/app/office/settlements/{$alpha->id}/{$changed->json('settlement_id')}/confirm", [], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'The investors can see their profit now');

        // A shown account stays shown when it is changed.
        $again = $this->postJson("{$url}/account", [...self::REPORT, 'selling_amount' => '140000', 'settled_on' => now()->toDateString()], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('message', 'The account is saved and the investors can see it');
        $settlement = ProjectSettlement::query()->withoutGlobalScopes()->findOrFail($again->json('settlement_id'));
        $this->assertSame(35000.0, (float) $settlement->net_profit);

        // Once someone is paid, the account no longer changes.
        $settlement->payouts()->firstOrFail()->forceFill(['payment_status' => 'paid', 'paid_at' => now()])->saveQuietly();
        $this->getJson("{$url}/report", $this->bearer($token))->assertOk()->assertJsonPath('can_account', false)->assertJsonPath('account.has_paid', true);
        $this->getJson("/api/v1/app/office/settlements/{$alpha->id}/{$settlement->id}", $this->bearer($token))->assertOk()->assertJsonPath('can_change_account', false);
        $this->postJson("{$url}/account", [...self::REPORT, 'settled_on' => now()->toDateString()], $this->bearer($token))->assertStatus(422);
        $this->assertSame(35000.0, (float) $settlement->fresh()->net_profit);

        // Someone who may not settle cannot make an account.
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $other = $this->project($alpha, 'Other trade', 'closed', endedDaysAgo: 3);
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$other->id}/account", [...self::REPORT, 'settled_on' => now()->toDateString()], $this->bearer($accountant))->assertForbidden();
    }

    public function test_only_people_allowed_to_settle_may_and_other_companies_stay_closed(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $ended = $this->project($alpha, 'Ended trade', 'running', endedDaysAgo: 2);
        $hidden = $this->project($gamma, 'Hidden', 'running', endedDaysAgo: 2);
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->getJson('/api/v1/app/office/settle', $this->bearer($accountant))
            ->assertOk()->assertJsonPath('can_settle', false)->assertJsonPath('items.0.can_report', false);
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", self::REPORT, $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/share", ['settled_on' => now()->toDateString()], $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/many", ['project_ids' => [$ended->id]], $this->bearer($accountant))->assertForbidden();

        $this->postJson("/api/v1/app/office/settle/{$gamma->id}/{$hidden->id}/report", self::REPORT, $this->bearer($manager))->assertNotFound();
        $this->getJson("/api/v1/app/office/settle/{$gamma->id}/{$hidden->id}/report", $this->bearer($manager))->assertNotFound();
        $this->assertSame(0, ProjectProfitReport::query()->withoutGlobalScopes()->count());
    }

    public function test_a_wrong_report_is_refused_in_plain_words(): void
    {
        $alpha = $this->company('Alpha');
        $ended = $this->project($alpha, 'Ended trade', 'running', endedDaysAgo: 2);
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", [...self::REPORT, 'selling_amount' => '-5'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Enter the selling amount (0 or more).');
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", [...self::REPORT, 'local_items' => [['label' => 'Rent', 'amount' => 'abc']]], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'Each amount must be a number, 0 or more.');
        $this->postJson("/api/v1/app/office/settle/{$alpha->id}/{$ended->id}/report", [...self::REPORT, 'purchase_items' => array_fill(0, 51, ['label' => 'x', 'amount' => 1])], $this->bearer($token))
            ->assertStatus(422);
        $this->assertSame(0, ProjectProfitReport::query()->withoutGlobalScopes()->count());
    }

    public function test_a_finished_cycle_sends_a_push_that_opens_profit_proposals(): void
    {
        $alpha = $this->company('Alpha');
        $manager = $this->staffOf($alpha, 'manager');
        $accountant = $this->staffOf($alpha, 'accountant');

        foreach ([$manager, $accountant] as $user) {
            [$sign] = MobileAppToken::issue($user, 'phone', '127.0.0.1');
            app(MobileAppPushService::class)->register($sign, 'fcm-token-'.$user->id.'-aaaaaaaaaaaaaaaaaaaa');
        }

        $sent = [];
        $this->app->instance(FirebaseHttpV1Sender::class, new class($sent) extends FirebaseHttpV1Sender
        {
            public function __construct(public array &$sent) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(string $token, string $title, string $body, array $data = [], string $channelId = 'app-updates'): FirebasePushResult
            {
                $this->sent[] = ['token' => $token, 'title' => $title, 'route' => $data['route'] ?? null];

                return FirebasePushResult::sent();
            }
        });

        $this->project($alpha, 'Cycle one', 'closed', endedDaysAgo: 1);
        $made = app(CompanyContext::class)->within($alpha, fn (): int => app(ProposalService::class)->generate($alpha));

        $this->assertSame(1, $made);
        // Only the person who may decide proposals gets it (the same people as the bell notification).
        $this->assertCount(1, $sent);
        $this->assertSame('proposals', $sent[0]['route']);
        $this->assertStringContainsString((string) $manager->id, $sent[0]['token']);
        $this->assertSame(1, $manager->notifications()->count());
    }

    private function project(Company $company, string $name, string $status, int $endedDaysAgo): InvestmentProject
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $name, $status, $endedDaysAgo): InvestmentProject {
            $end = now()->subDays($endedDaysAgo)->startOfDay();
            $project = InvestmentProject::query()->create([
                'company_id' => $company->id,
                'name' => $name,
                'duration_type' => 'custom_days',
                'trade_cycle_days' => 60,
                'start_date' => $end->copy()->subDays(60)->toDateString(),
                'end_date' => $end->toDateString(),
                'investor_share_percent' => 40,
                'channel_partner_share_percent' => 0,
                'company_share_percent' => 60,
                'status' => $status,
            ]);

            Investment::query()->create(['project_id' => $project->id, 'investor_id' => $this->investor($company)->id, 'amount' => 60000, 'payment_method' => 'bank', 'invested_at' => $end->copy()->subDays(60)->toDateString()]);

            return $project->refresh();
        });
    }

    private function investor(Company $company): Investor
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Investor '.(++self::$phone), 'phone' => '0171200'.self::$phone]);
        $investor->forceFill(['kyc_status' => Investor::KYC_VERIFIED, 'kyc_reviewed_at' => now()])->save();

        return $investor;
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'S'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'ims_enabled' => true,
            'ims_domain' => 'ims-'.strtolower($name).'-'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'-'.self::$prefix.'.test',
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'password' => 'a-strong-password-1']);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    private function tokenFor(User $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }
}
