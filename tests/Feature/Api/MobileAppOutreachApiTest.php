<?php

namespace Tests\Feature\Api;

use App\Ims\Feed\FeedService;
use App\Models\Company;
use App\Models\FeedPost;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\InvestorInvite;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\ProjectUpdate;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The IMS app's phase 2 office pages O17 project updates and feed posts, O18
 * investor invites and O19 all companies (docs/mobile-app/ARCHITECTURE.md):
 * the web's own permissions and services, and no other company's records.
 */
class MobileAppOutreachApiTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 9500;

    private static int $phone = 3000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Storage::fake('local');
        Storage::fake('public');
        Storage::fake(app(CompanyStorageService::class)->privateDiskName());
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    // ---- O17 Project updates -------------------------------------------

    public function test_a_manager_writes_a_project_update_with_photos_and_shows_it_later(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $project = $this->project($alpha, 'Dates import', 'running');
        $this->project($alpha, 'Old', 'settled');
        $this->project($gamma, 'Hidden', 'running');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $list = $this->getJson('/api/v1/app/office/project-updates', $this->bearer($token))->assertOk()->assertJsonPath('max_photos', 12);
        $this->assertSame(['Dates import'], array_column($list->json('projects'), 'name'));

        $this->post("/api/v1/app/office/project-updates/{$alpha->id}", [
            'project_id' => $project->id,
            'title' => 'Ship left Dubai',
            'body' => 'On the way to Chattogram.',
            'visible' => '0',
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], $this->bearer($token))->assertOk()->assertJsonPath('message', 'Update saved');

        $update = app(CompanyContext::class)->within($alpha, fn () => ProjectUpdate::query()->withCount('photos')->sole());
        $this->assertFalse($update->visible_to_investors);
        $this->assertSame(2, $update->photos_count);

        $list = $this->getJson('/api/v1/app/office/project-updates', $this->bearer($token))->assertOk();
        $this->assertSame(['Ship left Dubai'], array_column($list->json('items'), 'title'));
        $this->assertSame(2, $list->json('items.0.photos'));

        $this->postJson("/api/v1/app/office/project-updates/{$alpha->id}/{$update->id}/show", [], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Investors can see it now');
        $this->assertTrue($update->fresh()->visible_to_investors);
    }

    public function test_an_update_needs_a_title_an_open_project_and_its_own_company(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $project = $this->project($alpha, 'Dates import', 'running');
        $settled = $this->project($alpha, 'Old', 'settled');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->postJson("/api/v1/app/office/project-updates/{$alpha->id}", ['project_id' => $project->id, 'title' => ' '], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/project-updates/{$alpha->id}", ['project_id' => $settled->id, 'title' => 'News'], $this->bearer($token))
            ->assertStatus(422);
        $this->postJson("/api/v1/app/office/project-updates/{$gamma->id}", ['project_id' => $project->id, 'title' => 'News'], $this->bearer($token))
            ->assertNotFound();

        // An accountant has no "Project updates" permission on the web, so none here.
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $this->getJson('/api/v1/app/office/project-updates', $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/project-updates/{$alpha->id}", ['project_id' => $project->id, 'title' => 'News'], $this->bearer($accountant))->assertForbidden();

        $this->assertSame(0, ProjectUpdate::query()->withoutGlobalScopes()->count());
    }

    public function test_a_posted_update_opens_with_its_photos_and_goes_to_trash_after_its_title_is_typed(): void
    {
        $alpha = $this->company('Alpha');
        $project = $this->project($alpha, 'Dates import', 'running');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->post("/api/v1/app/office/project-updates/{$alpha->id}", [
            'project_id' => $project->id, 'title' => 'Goods reached port', 'body' => 'All boxes are fine.', 'visible' => '1',
            'photos' => [UploadedFile::fake()->image('a.jpg')],
        ], $this->bearer($token))->assertOk();
        $update = app(CompanyContext::class)->within($alpha, fn () => ProjectUpdate::query()->sole());

        $one = $this->getJson("/api/v1/app/office/project-updates/{$alpha->id}/{$update->id}", $this->bearer($token))->assertOk()
            ->assertJsonPath('title', 'Goods reached port')->assertJsonPath('can_delete', true);
        $this->assertCount(1, $one->json('photo_urls'));

        $this->postJson("/api/v1/app/office/project-updates/{$alpha->id}/{$update->id}/trash", ['title' => 'Goods'], $this->bearer($token))->assertStatus(422);
        $this->assertNotSoftDeleted($update);

        $this->postJson("/api/v1/app/office/project-updates/{$alpha->id}/{$update->id}/trash", ['title' => 'Goods reached port'], $this->bearer($token))
            ->assertOk()->assertJsonPath('message', 'Moved to Trash');
        $this->assertSoftDeleted($update);
        $this->assertSame([], $this->getJson('/api/v1/app/office/project-updates', $this->bearer($token))->json('items'));
    }

    // ---- O17 Feed posts ------------------------------------------------

    public function test_a_manager_posts_to_the_feed_with_a_picture(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));
        app(CompanyContext::class)->within($gamma, fn () => FeedPost::query()->create(['company_id' => $gamma->id, 'kind' => 'post', 'body' => 'Hidden', 'published_at' => now()]));

        $this->post("/api/v1/app/office/feed/{$alpha->id}", [
            'kind' => 'news',
            'title' => 'Eid holiday',
            'body' => 'The office is closed for three days.',
            'comments' => '0',
            'images' => [UploadedFile::fake()->image('eid.jpg')],
        ], $this->bearer($token))->assertOk()->assertJsonPath('message', 'Posted');

        $list = $this->getJson('/api/v1/app/office/feed', $this->bearer($token))->assertOk()->assertJsonPath('can_write', true);
        $this->assertSame(['Eid holiday'], array_column($list->json('items'), 'title'));
        // The "Post as" switch: only the companies this person may open, with their logos.
        $this->assertSame(['Alpha'], array_column($list->json('companies'), 'name'));
        $this->assertArrayHasKey('logo_url', $list->json('companies.0'));

        $post = app(CompanyContext::class)->within($alpha, fn () => FeedPost::query()->withCount('images')->sole());
        $this->assertFalse($post->comments_enabled);
        $this->assertSame(1, $post->images_count);

        $this->postJson("/api/v1/app/office/feed/{$alpha->id}", ['kind' => 'post', 'body' => ''], $this->bearer($token))->assertStatus(422);
        $this->postJson("/api/v1/app/office/feed/{$alpha->id}", ['kind' => 'post', 'body' => 'x', 'link_url' => 'not a link'], $this->bearer($token))->assertStatus(422);

        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $this->getJson('/api/v1/app/office/feed', $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/feed/{$alpha->id}", ['kind' => 'post', 'body' => 'x'], $this->bearer($accountant))->assertForbidden();
    }

    /**
     * Owner 2026-12-16: a CEO post did not reach the investor portal. An investor reads only the feed
     * of a company where they hold an account, so "Post as" puts the company with the most investors
     * first (the app's default) and says how many will see it (the list used to go by name).
     */
    public function test_post_as_puts_the_company_whose_investors_read_the_feed_first(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');
        $user = $this->staffOf($alpha, 'manager');
        $user->companies()->attach($beta->getKey(), ['role' => 'manager', 'is_default' => false]);
        $token = $this->tokenFor($user->fresh());

        foreach (['01713990001', '01713990002'] as $phone) {
            $investor = $this->investor($beta, $phone);
            app(InvestorPortalAccountService::class)->ensureAccount($investor);
        }

        $list = $this->getJson('/api/v1/app/office/feed', $this->bearer($token))->assertOk();
        $this->assertSame(['Beta', 'Alpha'], array_column($list->json('companies'), 'name'));
        $this->assertSame([2, 0], array_column($list->json('companies'), 'investors'));
    }

    /**
     * Owner 2026-12-17: a post on the CEO's Feed opens with its comments and who wrote them, as on the
     * web's post page; a comment can be hidden by someone allowed to moderate the feed.
     */
    public function test_a_post_opens_with_its_comments_and_writers_and_a_comment_can_be_hidden(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->post("/api/v1/app/office/feed/{$alpha->id}", [
            'kind' => 'news',
            'title' => 'Eid holiday',
            'body' => 'The office is closed for three days.',
            'images' => [UploadedFile::fake()->image('eid.jpg')],
        ], $this->bearer($token))->assertOk();

        $investor = $this->investor($alpha, '01713990011');
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        [$post, $comment] = app(CompanyContext::class)->within($alpha, function () use ($account): array {
            $post = FeedPost::query()->sole();

            return [$post, app(FeedService::class)->comment($post, $account, 'Alhamdulillah, great news')];
        });

        $page = $this->getJson("/api/v1/app/office/feed/{$alpha->id}/{$post->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('title', 'Eid holiday')
            ->assertJsonPath('body', 'The office is closed for three days.')
            ->assertJsonPath('comments_count', 1)
            ->assertJsonPath('comments.0.author', $account->name)
            ->assertJsonPath('comments.0.body', 'Alhamdulillah, great news')
            ->assertJsonPath('comments.0.hidden', false);
        $this->assertCount(1, $page->json('images'));
        $this->get($page->json('images.0'), $this->bearer($token))->assertOk();

        $canHide = $page->json('can_hide');
        if ($canHide) {
            $this->postJson("/api/v1/app/office/feed/{$alpha->id}/comments/{$comment->id}/hide", [], $this->bearer($token))
                ->assertOk()->assertJsonPath('message', 'Comment hidden');
            $this->getJson("/api/v1/app/office/feed/{$alpha->id}/{$post->id}", $this->bearer($token))->assertJsonPath('comments.0.hidden', true);
        } else {
            $this->postJson("/api/v1/app/office/feed/{$alpha->id}/comments/{$comment->id}/hide", [], $this->bearer($token))->assertForbidden();
        }

        // Another company's post, or a person without the feed permissions, gets nothing.
        $hidden = app(CompanyContext::class)->within($gamma, fn () => FeedPost::query()->create(['company_id' => $gamma->id, 'kind' => 'post', 'body' => 'Hidden', 'published_at' => now()]));
        $this->getJson("/api/v1/app/office/feed/{$gamma->id}/{$hidden->id}", $this->bearer($token))->assertNotFound();
        $this->getJson("/api/v1/app/office/feed/{$alpha->id}/{$hidden->id}", $this->bearer($token))->assertNotFound();
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $this->getJson("/api/v1/app/office/feed/{$alpha->id}/{$post->id}", $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/feed/{$alpha->id}/comments/{$comment->id}/hide", [], $this->bearer($accountant))->assertForbidden();
    }

    public function test_the_post_text_keeps_bold_and_italic_and_never_its_own_html(): void
    {
        $this->assertSame(
            '<strong>Eid</strong> sale on <em>gift boxes</em> &lt;b&gt;now&lt;/b&gt;',
            FeedPost::formatBody('**Eid** sale on _gift boxes_ <b>now</b>'),
        );
        // A web address or an e-mail with underscores stays as it is.
        $this->assertSame('mail sales_team_bd@example.com', FeedPost::formatBody('mail sales_team_bd@example.com'));
        $this->assertSame('a ** b ** c', FeedPost::formatBody('a ** b ** c'));
    }

    // ---- O18 Investor invites ------------------------------------------

    public function test_an_invite_gives_back_a_link_to_share_and_can_be_cancelled(): void
    {
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $group = InvestorGroup::query()->withoutGlobalScopes()->create(['company_id' => $alpha->id, 'name' => 'Gadget']);

        // Owner 2026-12-17: the group or project is a must.
        $this->postJson("/api/v1/app/office/invites/{$alpha->id}", ['contact' => '01712345678', 'name' => 'Rahim'], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');

        $made = $this->postJson("/api/v1/app/office/invites/{$alpha->id}", ['contact' => '01712345678', 'name' => 'Rahim', 'place' => 'group:'.$group->id], $this->bearer($token))
            ->assertOk()->assertJsonPath('sent', false)->assertJsonPath('valid_days', 14);
        $this->assertStringContainsString('/join/', (string) $made->json('link'));

        $list = $this->getJson('/api/v1/app/office/invites', $this->bearer($token))->assertOk();
        $this->assertSame('waiting', $list->json('items.0.status'));
        $this->assertStringContainsString('Gadget', (string) $list->json('items.0.place'));
        $this->assertSame('group:'.$group->id, $list->json('companies.0.places.0.key'));
        $this->assertTrue($list->json('items.0.can_cancel'));
        $this->assertSame([$alpha->id], array_column($list->json('companies'), 'company_id'));

        $id = $list->json('items.0.id');
        $this->postJson("/api/v1/app/office/invites/{$alpha->id}/{$id}/cancel", [], $this->bearer($token))->assertOk()->assertJsonPath('message', 'Invite cancelled');
        $this->assertNotNull(InvestorInvite::query()->withoutGlobalScopes()->findOrFail($id)->revoked_at);

        // Once cancelled it cannot be cancelled again.
        $this->postJson("/api/v1/app/office/invites/{$alpha->id}/{$id}/cancel", [], $this->bearer($token))->assertStatus(422);
    }

    public function test_an_investor_who_joined_through_an_invite_for_a_group_is_offered_that_group(): void
    {
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->staffOf($alpha, 'super_admin'));
        $group = InvestorGroup::query()->withoutGlobalScopes()->create(['company_id' => $alpha->id, 'name' => 'Gadget']);
        $this->postJson("/api/v1/app/office/invites/{$alpha->id}", ['contact' => '01712345670', 'place' => 'group:'.$group->id], $this->bearer($token))->assertOk();

        // Joined (InviteService::complete marks the invite used by the new investor).
        $investor = $this->investor($alpha, '01712345670');
        InvestorInvite::query()->withoutGlobalScopes()->latest('id')->firstOrFail()->forceFill(['used_at' => now(), 'investor_id' => $investor->id])->save();

        $this->getJson("/api/v1/app/office/investors/{$alpha->id}/{$investor->id}", $this->bearer($token))->assertOk()
            ->assertJsonPath('invited_for.key', 'group:'.$group->id);

        // Once the money is in, the offer is gone.
        $this->postJson("/api/v1/app/office/investors/{$alpha->id}/{$investor->id}/place", [
            'place' => 'group:'.$group->id, 'amount' => '10000', 'invested_at' => now()->toDateString(), 'payment_method' => 'cash', 'pending' => true,
        ], $this->bearer($token))->assertOk();
        $this->getJson("/api/v1/app/office/investors/{$alpha->id}/{$investor->id}", $this->bearer($token))->assertOk()
            ->assertJsonPath('invited_for', null);
    }

    public function test_an_invite_follows_the_web_rules(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $manager = $this->staffOf($alpha, 'manager');
        $token = $this->tokenFor($manager);
        $this->investor($alpha, '01799999999');

        // Not a phone or an e-mail; already an investor: the service's own refusals.
        $this->postJson("/api/v1/app/office/invites/{$alpha->id}", ['contact' => ''], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/invites/{$alpha->id}", ['contact' => '01799999999'], $this->bearer($token))->assertStatus(422);
        $this->postJson("/api/v1/app/office/invites/{$gamma->id}", ['contact' => '01712345678'], $this->bearer($token))->assertNotFound();

        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $this->getJson('/api/v1/app/office/invites', $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/invites/{$alpha->id}", ['contact' => '01712345678'], $this->bearer($accountant))->assertForbidden();

        $this->assertSame(0, InvestorInvite::query()->withoutGlobalScopes()->count());
    }

    // ---- O19 All companies ---------------------------------------------

    public function test_all_companies_lists_each_open_company_on_its_own(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');
        $gamma = $this->company('Gamma');
        $manager = $this->staffOf($alpha, 'manager');
        $manager->companies()->attach($beta->getKey(), ['role' => 'manager', 'is_default' => false]);
        $project = $this->project($alpha, 'Dates import', 'running');
        app(CompanyContext::class)->within($alpha, fn () => Investment::query()->create(['project_id' => $project->id, 'investor_id' => $this->investor($alpha)->id, 'amount' => 50000, 'payment_method' => 'bank', 'invested_at' => now()->subDays(5)->toDateString()])->forceFill(['status' => Investment::STATUS_ACTIVE])->save());
        $this->project($gamma, 'Hidden', 'running');

        $list = $this->getJson('/api/v1/app/office/companies', $this->bearer($this->tokenFor($manager->fresh())))->assertOk();
        $names = array_column($list->json('items'), 'company');
        sort($names);
        $this->assertSame(['Alpha', 'Beta'], $names);

        $row = collect($list->json('items'))->firstWhere('company', 'Alpha');
        $this->assertSame('BDT', $row['currency']);
        $this->assertSame(['Dates import'], array_column($row['projects'], 'name'));
        $this->assertSame('50000.00', $row['projects'][0]['invested']);
        $this->assertSame([], collect($list->json('items'))->firstWhere('company', 'Beta')['projects']);
    }

    // ---- Helpers -------------------------------------------------------

    private function project(Company $company, string $name, string $status): InvestmentProject
    {
        return app(CompanyContext::class)->within($company, fn (): InvestmentProject => InvestmentProject::query()->create([
            'company_id' => $company->id,
            'name' => $name,
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->subDays(60)->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 0,
            'company_share_percent' => 60,
            'status' => $status,
        ]));
    }

    private function investor(Company $company, ?string $phone = null): Investor
    {
        return Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Investor '.(++self::$phone), 'phone' => $phone ?? '0171300'.self::$phone]);
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'U'.(++self::$prefix),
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
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'password' => self::PASSWORD]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    private function tokenFor(User|InvestorPortalAccount $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }
}
