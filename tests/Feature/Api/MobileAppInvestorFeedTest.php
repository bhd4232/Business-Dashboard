<?php

namespace Tests\Feature\Api;

use App\Ims\Files\ImsFiles;
use App\Models\ChannelPartner;
use App\Models\Company;
use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\FeedPostImage;
use App\Models\FeedPostView;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Investor Portal phase 2 on the phone: I8 Feed (posts, pictures, likes, comments). */
class MobileAppInvestorFeedTest extends TestCase
{
    use RefreshDatabase;

    private static int $prefix = 8500;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_feed_lists_pinned_then_newest_posts_records_seen_and_hides_other_commenter_names(): void
    {
        Storage::fake('local');
        $company = $this->company('Alpha', ims: true);
        $a = $this->account($company, '01711000501', 'Investor A');
        $b = $this->account($company, '01711000502', 'Secret Name B');

        $older = $this->feedPost($company, 'Older', 'First body', publishedAt: now()->subDays(2));
        $pinned = $this->feedPost($company, 'Pinned', 'Important notice', isPinned: true, publishedAt: now()->subDays(5));
        $newest = $this->feedPost($company, 'Newest', 'Fresh news', kind: 'news', linkUrl: 'https://example.com', publishedAt: now()->subHour());
        $draft = $this->feedPost($company, 'Draft', 'Hidden', publishedAt: null);
        $image = $this->image($company, $newest);

        FeedComment::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'post_id' => $newest->id,
            'investor_portal_account_id' => $b->id,
            'body' => 'Nice update',
        ]);
        FeedComment::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'post_id' => $newest->id,
            'investor_portal_account_id' => $a->id,
            'body' => 'Thanks!',
        ]);
        FeedComment::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'post_id' => $newest->id,
            'investor_portal_account_id' => $b->id,
            'body' => 'Hidden comment',
            'hidden_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/app/investor/feed', $this->bearer($a))->assertOk()->json();

        $this->assertTrue($response['ims_live']);
        $this->assertSame([$pinned->id, $newest->id, $older->id], array_column($response['items'], 'id'));
        $this->assertNotContains($draft->id, array_column($response['items'], 'id'));

        // Opening the feed records seen for every visible post.
        $this->assertSame(3, FeedPostView::query()->withoutGlobalScopes()->where('investor_portal_account_id', $a->id)->count());

        $newRow = $response['items'][1];
        $this->assertSame('news', $newRow['kind']);
        $this->assertSame('https://example.com', $newRow['link_url']);
        $this->assertCount(1, $newRow['images']);
        $this->assertSame("/api/v1/app/investor/feed/{$company->id}/images/{$image->id}", $newRow['images'][0]);
        $this->assertCount(2, $newRow['comments']);
        $this->assertFalse($newRow['comments'][0]['mine']);
        $this->assertSame(__('An investor'), $newRow['comments'][0]['author']);
        $this->assertTrue($newRow['comments'][1]['mine']);
        $this->assertSame(__('You'), $newRow['comments'][1]['author']);
        $this->assertStringNotContainsString('Secret Name B', json_encode($response) ?: '');

        // Image streams with the investor's Bearer token.
        $this->get($newRow['images'][0], $this->bearer($a))->assertOk();
    }

    public function test_investor_can_like_and_unlike_a_post(): void
    {
        $company = $this->company('Alpha', ims: true);
        $account = $this->account($company, '01711000511', 'Investor A');
        $post = $this->feedPost($company, 'Title', 'Body');
        $headers = $this->bearer($account);

        $liked = $this->postJson("/api/v1/app/investor/feed/{$company->id}/{$post->id}/like", [], $headers)->assertOk()->json();
        $this->assertTrue($liked['liked']);
        $this->assertSame(1, $liked['likes_count']);

        $feed = $this->getJson('/api/v1/app/investor/feed', $headers)->assertOk()->json();
        $this->assertTrue($feed['items'][0]['liked_by_me']);
        $this->assertSame(1, $feed['items'][0]['likes_count']);

        $unliked = $this->postJson("/api/v1/app/investor/feed/{$company->id}/{$post->id}/like", [], $headers)->assertOk()->json();
        $this->assertFalse($unliked['liked']);
        $this->assertSame(0, $unliked['likes_count']);
    }

    public function test_comment_validation_closed_comments_and_delete_own_only(): void
    {
        $company = $this->company('Alpha', ims: true);
        $a = $this->account($company, '01711000521', 'Investor A');
        $b = $this->account($company, '01711000522', 'Investor B');
        $open = $this->feedPost($company, 'Open', 'Body', commentsEnabled: true);
        $closed = $this->feedPost($company, 'Closed', 'Body', commentsEnabled: false);

        // Valid comment works.
        $created = $this->postJson("/api/v1/app/investor/feed/{$company->id}/{$open->id}/comments", ['body' => 'Great news'], $this->bearer($a))
            ->assertOk()->json();
        $commentId = $created['comment']['id'];
        $this->assertTrue($created['comment']['mine']);
        $this->assertSame('Great news', $created['comment']['body']);

        // Blank comment is refused (422).
        $this->postJson("/api/v1/app/investor/feed/{$company->id}/{$open->id}/comments", ['body' => '   '], $this->bearer($a))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // Comments closed is refused (422).
        $this->postJson("/api/v1/app/investor/feed/{$company->id}/{$closed->id}/comments", ['body' => 'Hello'], $this->bearer($a))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // Another investor cannot delete A's comment.
        $this->postJson("/api/v1/app/investor/feed/{$company->id}/comments/{$commentId}/delete", [], $this->bearer($b))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');
        $this->assertNotNull(FeedComment::query()->withoutGlobalScopes()->find($commentId));

        // Writer can delete their own comment.
        $this->postJson("/api/v1/app/investor/feed/{$company->id}/comments/{$commentId}/delete", [], $this->bearer($a))
            ->assertOk();
        $this->assertNull(FeedComment::query()->withoutGlobalScopes()->withoutTrashed()->find($commentId));
    }

    public function test_other_company_posts_comments_and_images_return_404(): void
    {
        Storage::fake('local');
        $alpha = $this->company('Alpha', ims: true);
        $beta = $this->company('Beta', ims: true);
        $a = $this->account($alpha, '01711000531', 'Investor A');
        $b = $this->account($beta, '01711000532', 'Investor B');
        $betaPost = $this->feedPost($beta, 'Beta only', 'Secret');
        $betaImage = $this->image($beta, $betaPost);
        $betaComment = FeedComment::query()->withoutGlobalScopes()->create([
            'company_id' => $beta->id,
            'post_id' => $betaPost->id,
            'investor_portal_account_id' => $b->id,
            'body' => 'Beta comment',
        ]);

        $headers = $this->bearer($a);
        $this->assertSame([], $this->getJson('/api/v1/app/investor/feed', $headers)->assertOk()->json('items'));
        $this->postJson("/api/v1/app/investor/feed/{$beta->id}/{$betaPost->id}/like", [], $headers)->assertNotFound();
        $this->postJson("/api/v1/app/investor/feed/{$beta->id}/{$betaPost->id}/comments", ['body' => 'Hi'], $headers)->assertNotFound();
        $this->postJson("/api/v1/app/investor/feed/{$beta->id}/comments/{$betaComment->id}/delete", [], $headers)->assertNotFound();
        $this->get("/api/v1/app/investor/feed/{$beta->id}/images/{$betaImage->id}", $headers)->assertNotFound();
        // Passing Alpha's company ID with Beta's post/image ID is also 404.
        $this->postJson("/api/v1/app/investor/feed/{$alpha->id}/{$betaPost->id}/like", [], $headers)->assertNotFound();
        $this->get("/api/v1/app/investor/feed/{$alpha->id}/images/{$betaImage->id}", $headers)->assertNotFound();
    }

    public function test_channel_partner_can_also_read_and_interact_with_feed(): void
    {
        $company = $this->company('Alpha', ims: true);
        $partner = ChannelPartner::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Partner One',
            'phone' => '01711000541',
        ]);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($partner);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => 'a-strong-password-1'])->save();
        $post = $this->feedPost($company, 'Partner post', 'Hello holders');

        $headers = $this->bearer($account);
        $feed = $this->getJson('/api/v1/app/investor/feed', $headers)->assertOk()->json();
        $this->assertCount(1, $feed['items']);
        $this->postJson("/api/v1/app/investor/feed/{$company->id}/{$post->id}/like", [], $headers)->assertOk();
    }

    public function test_without_ims_feed_is_empty_and_actions_are_404(): void
    {
        $off = $this->company('Beta', ims: false);
        $account = $this->account($off, '01711000551', 'Investor C');
        $post = $this->feedPost($off, 'Hidden', 'Should not show');
        $headers = $this->bearer($account);

        $response = $this->getJson('/api/v1/app/investor/feed', $headers)->assertOk()->json();
        $this->assertFalse($response['ims_live']);
        $this->assertSame([], $response['items']);
        $this->postJson("/api/v1/app/investor/feed/{$off->id}/{$post->id}/like", [], $headers)->assertNotFound();
        $this->postJson("/api/v1/app/investor/feed/{$off->id}/{$post->id}/comments", ['body' => 'Hi'], $headers)->assertNotFound();
    }

    public function test_feed_routes_require_investor_token(): void
    {
        $this->getJson('/api/v1/app/investor/feed')->assertUnauthorized();
        $this->postJson('/api/v1/app/investor/feed/1/1/like', [])->assertUnauthorized();
        $this->postJson('/api/v1/app/investor/feed/1/1/comments', ['body' => 'Hi'])->assertUnauthorized();
        $this->postJson('/api/v1/app/investor/feed/1/comments/1/delete', [])->assertUnauthorized();
        $this->get('/api/v1/app/investor/feed/1/images/1')->assertUnauthorized();
    }

    private function feedPost(
        Company $company,
        ?string $title,
        string $body,
        string $kind = 'post',
        ?string $linkUrl = null,
        bool $isPinned = false,
        bool $commentsEnabled = true,
        mixed $publishedAt = 'now',
    ): FeedPost {
        $author = User::query()->first() ?? User::factory()->create();

        return FeedPost::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'kind' => $kind,
            'title' => $title,
            'body' => $body,
            'link_url' => $linkUrl,
            'is_pinned' => $isPinned,
            'comments_enabled' => $commentsEnabled,
            'published_at' => $publishedAt === 'now' ? now()->subMinute() : $publishedAt,
            'created_by' => $author->id,
        ]);
    }

    private function image(Company $company, FeedPost $post): FeedPostImage
    {
        $tmp = tempnam(sys_get_temp_dir(), 'feed-img');
        // Valid 1x1 PNG bytes so ImsFiles::sniff() accepts it.
        file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $stored = app(ImsFiles::class)->store($company, 'feed', $tmp, ImsFiles::IMAGES, 'images');
        @unlink($tmp);

        return FeedPostImage::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'post_id' => $post->id,
            'path' => $stored['path'],
            'sort' => 0,
        ]);
    }

    private function company(string $name, bool $ims): Company
    {
        $prefix = ++self::$prefix;
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'F'.$prefix,
            'currency' => 'BDT',
            'is_active' => true,
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'-'.$prefix.'.test',
            ...($ims ? ['ims_enabled' => true, 'ims_domain' => 'ims-'.strtolower($name).'-'.$prefix.'.test'] : []),
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function account(Company $company, string $phone, string $name): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone]);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => 'a-strong-password-1'])->save();

        return $account;
    }

    /** @return array<string, string> */
    private function bearer(InvestorPortalAccount $account): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($account, 'test phone')[1]];
    }
}
