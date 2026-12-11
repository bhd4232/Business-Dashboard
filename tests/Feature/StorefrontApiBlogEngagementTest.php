<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Blog engagement for the Next.js website (Noor Solar move, step 1b): `GET /blog/{slug}/engagement`,
 * `GET|POST /blog/{slug}/comments`, `POST /blog/{slug}/like`, `POST /blog/{slug}/view`,
 * `POST /blog/comments/{comment}/like` and `POST /blog/subscribe`, with the Noor Solar website's own limits.
 */
class StorefrontApiBlogEngagementTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected StorefrontBlogPost $post;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeSite('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
        $this->post = $this->article('dc-cable-sizing');
    }

    public function test_every_call_needs_the_company_key(): void
    {
        $this->getJson('/api/v1/storefront/blog/dc-cable-sizing/comments')->assertUnauthorized();
        $this->postJson('/api/v1/storefront/blog/dc-cable-sizing/like')->assertUnauthorized();
        $this->postJson('/api/v1/storefront/blog/subscribe', ['email' => 'a@example.test'])->assertUnauthorized();
    }

    public function test_a_comment_is_shown_at_once_without_the_authors_email(): void
    {
        $response = $this->api('POST', 'blog/dc-cable-sizing/comments', [
            'author_name' => '  Karim  ',
            'author_email' => 'Karim@Example.TEST',
            'company' => 'Karim Textiles',
            'content' => 'Very useful, thank you.',
            'client_ip' => '203.0.113.5',
        ])->assertCreated();

        $this->assertSame(['id', 'parent_id', 'author_name', 'company', 'content', 'likes_count', 'created_at'], array_keys($response->json('data')));
        $response->assertJsonPath('data.author_name', 'Karim')
            ->assertJsonPath('data.company', 'Karim Textiles')
            ->assertJsonPath('data.likes_count', 0)
            ->assertJsonPath('data.parent_id', null);

        $stored = StorefrontBlogComment::query()->sole();
        $this->assertSame(StorefrontBlogComment::STATUS_APPROVED, $stored->status);
        $this->assertSame('karim@example.test', $stored->author_email);
        $this->assertSame($this->company->getKey(), $stored->company_id);
        $this->assertSame($this->post->getKey(), $stored->storefront_blog_post_id);

        $list = $this->api('GET', 'blog/dc-cable-sizing/comments')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertArrayNotHasKey('author_email', $list[0]);
    }

    public function test_a_reply_must_answer_an_approved_comment_of_the_same_post(): void
    {
        $parent = $this->comment($this->post, 'First');
        $hidden = $this->comment($this->post, 'Hidden', StorefrontBlogComment::STATUS_HIDDEN);
        $elsewhere = $this->comment($this->article('other-post'), 'Elsewhere');

        $this->api('POST', 'blog/dc-cable-sizing/comments', $this->commentBody(['parent_id' => $parent->getKey()]))
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $parent->getKey());

        foreach ([$hidden->getKey(), $elsewhere->getKey(), 999999] as $parentId) {
            $this->api('POST', 'blog/dc-cable-sizing/comments', $this->commentBody(['parent_id' => $parentId]))
                ->assertStatus(422)
                ->assertJsonPath('error', 'parent_not_found');
        }
    }

    public function test_wrong_input_is_refused_and_a_draft_or_unknown_post_is_not_found(): void
    {
        $this->api('POST', 'blog/dc-cable-sizing/comments', ['author_name' => 'K', 'content' => 'no'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['author_name', 'content']);
        $this->api('POST', 'blog/dc-cable-sizing/comments', $this->commentBody(['author_email' => 'not-an-address']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['author_email']);

        StorefrontBlogPost::query()->create(['title' => 'Draft', 'slug' => 'draft-post', 'content' => 'Not yet.']);
        $this->article('gone-post')->delete();

        foreach (['draft-post', 'gone-post', 'nothing-here'] as $slug) {
            $this->api('POST', "blog/{$slug}/comments", $this->commentBody())->assertNotFound()->assertJsonPath('error', 'post_not_found');
            $this->api('POST', "blog/{$slug}/like")->assertNotFound();
            $this->api('POST', "blog/{$slug}/view")->assertNotFound();
            $this->api('GET', "blog/{$slug}/engagement")->assertNotFound();
        }

        $this->assertSame(0, StorefrontBlogComment::query()->count());
    }

    public function test_only_approved_comments_are_listed_newest_first_and_counted(): void
    {
        $this->travel(-2)->hours();
        $older = $this->comment($this->post, 'Older');
        $this->travelBack();
        $newer = $this->comment($this->post, 'Newer');
        $this->comment($this->post, 'Waiting', StorefrontBlogComment::STATUS_PENDING);
        $this->comment($this->post, 'Hidden', StorefrontBlogComment::STATUS_HIDDEN);
        $this->comment($this->post, 'Deleted')->delete();
        $this->post->forceFill(['likes_count' => 4, 'views_count' => 120])->save();

        $data = $this->api('GET', 'blog/dc-cable-sizing/engagement')->assertOk()->json('data');

        $this->assertSame(4, $data['likes_count']);
        $this->assertSame(120, $data['views_count']);
        $this->assertSame(2, $data['comments_count']);
        $this->assertSame([$newer->getKey(), $older->getKey()], array_column($data['comments'], 'id'));

        $article = $this->api('GET', 'blog/dc-cable-sizing')->assertOk()->json('data');
        $this->assertSame([4, 120, 2], [$article['likes_count'], $article['views_count'], $article['comments_count']]);
    }

    public function test_the_list_cards_carry_the_counters_with_approved_comments_only(): void
    {
        $this->comment($this->post, 'Shown');
        $this->comment($this->post, 'Shown too');
        $this->comment($this->post, 'Waiting', StorefrontBlogComment::STATUS_PENDING);
        $this->comment($this->post, 'Hidden', StorefrontBlogComment::STATUS_HIDDEN);
        $this->post->forceFill(['likes_count' => 7, 'views_count' => 33])->save();

        $card = collect($this->api('GET', 'blog')->assertOk()->json('data'))->firstWhere('slug', 'dc-cable-sizing');

        $this->assertSame([7, 33, 2], [$card['likes_count'], $card['views_count'], $card['comments_count']]);
    }

    public function test_like_and_unlike_never_go_below_zero_and_do_not_touch_the_post(): void
    {
        $updatedAt = $this->post->fresh()->updated_at;
        $this->travel(5)->minutes();

        $this->api('POST', 'blog/dc-cable-sizing/like')->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->api('POST', 'blog/dc-cable-sizing/like', ['action' => 'like'])->assertJsonPath('data.likes_count', 2);
        $this->api('POST', 'blog/dc-cable-sizing/like', ['action' => 'unlike'])->assertJsonPath('data.likes_count', 1);
        $this->api('POST', 'blog/dc-cable-sizing/like', ['action' => 'unlike'])->assertJsonPath('data.likes_count', 0);
        $this->api('POST', 'blog/dc-cable-sizing/like', ['action' => 'unlike'])->assertJsonPath('data.likes_count', 0);

        $this->assertTrue($this->post->fresh()->updated_at->equalTo($updatedAt), 'a like is not an edit of the post');
    }

    public function test_a_view_counts_up_to_ten_a_minute_per_visitor_and_post(): void
    {
        foreach (range(1, 10) as $count) {
            $this->api('POST', 'blog/dc-cable-sizing/view', ['client_ip' => '203.0.113.20'])->assertOk()->assertJsonPath('data.views_count', $count);
        }

        $this->api('POST', 'blog/dc-cable-sizing/view', ['client_ip' => '203.0.113.20'])->assertOk()->assertJsonPath('data.views_count', null);
        $this->api('POST', 'blog/dc-cable-sizing/view', ['client_ip' => '198.51.100.7'])->assertJsonPath('data.views_count', 11);
        $this->assertSame(11, $this->post->fresh()->views_count);
    }

    public function test_the_view_limit_is_a_route_throttle_per_visitor_and_article(): void
    {
        $other = $this->article('inverter-sizing');

        foreach (range(1, 10) as $count) {
            $this->api('POST', 'blog/dc-cable-sizing/view', ['client_ip' => '203.0.113.30'])->assertOk();
        }

        // The eleventh view of the same article answers like the website: 200 with no count, and the limit headers.
        $this->api('POST', 'blog/dc-cable-sizing/view', ['client_ip' => '203.0.113.30'])
            ->assertOk()
            ->assertJsonPath('data.views_count', null)
            ->assertHeader('X-RateLimit-Limit', '10');

        // Another article of the same visitor has its own ten.
        $this->api('POST', 'blog/inverter-sizing/view', ['client_ip' => '203.0.113.30'])->assertOk()->assertJsonPath('data.views_count', 1);
        $this->assertSame(1, $other->fresh()->views_count);
        $this->assertSame(10, $this->post->fresh()->views_count);
    }

    public function test_a_comment_like_works_only_on_an_approved_comment_of_a_published_post(): void
    {
        $comment = $this->comment($this->post, 'Nice');
        $hidden = $this->comment($this->post, 'Hidden', StorefrontBlogComment::STATUS_HIDDEN);
        $draft = StorefrontBlogPost::query()->create(['title' => 'Draft', 'slug' => 'draft-post', 'content' => 'x']);
        $onDraft = $this->comment($draft, 'On a draft');

        $this->api('POST', "blog/comments/{$comment->getKey()}/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->api('POST', "blog/comments/{$comment->getKey()}/like", ['action' => 'unlike'])->assertJsonPath('data.likes_count', 0);
        $this->api('POST', "blog/comments/{$comment->getKey()}/like", ['action' => 'unlike'])->assertJsonPath('data.likes_count', 0);

        $this->api('POST', "blog/comments/{$hidden->getKey()}/like")->assertNotFound()->assertJsonPath('error', 'comment_not_found');
        $this->api('POST', "blog/comments/{$onDraft->getKey()}/like")->assertNotFound();
    }

    public function test_subscribing_keeps_one_row_per_address_and_brings_one_back_from_trash(): void
    {
        $this->api('POST', 'blog/subscribe', ['email' => ' Reader@Example.TEST ', 'locale' => 'bn'])
            ->assertOk()
            ->assertJsonPath('data.subscribed', true)
            ->assertJsonPath('data.already_subscribed', false);
        $this->api('POST', 'blog/subscribe', ['email' => 'reader@example.test'])->assertJsonPath('data.already_subscribed', true);

        $subscriber = StorefrontBlogSubscriber::query()->sole();
        $this->assertSame(['reader@example.test', 'bn'], [$subscriber->email, $subscriber->locale]);

        $subscriber->delete();
        $this->api('POST', 'blog/subscribe', ['email' => 'reader@example.test', 'locale' => 'en'])->assertJsonPath('data.already_subscribed', false);
        $this->assertNotSoftDeleted($subscriber);
        $this->assertSame('en', $subscriber->fresh()->locale);
        $this->assertSame(1, StorefrontBlogSubscriber::query()->withTrashed()->count());

        $this->api('POST', 'blog/subscribe', ['email' => 'nope'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->api('POST', 'blog/subscribe', ['email' => 'x@example.test', 'locale' => 'fr'])->assertStatus(422)->assertJsonValidationErrors(['locale']);
    }

    public function test_the_website_limits_per_visitor(): void
    {
        foreach (range(1, 8) as $i) {
            $this->api('POST', 'blog/dc-cable-sizing/comments', $this->commentBody(['client_ip' => '203.0.113.30']))->assertCreated();
        }
        $this->api('POST', 'blog/dc-cable-sizing/comments', $this->commentBody(['client_ip' => '203.0.113.30']))->assertStatus(429);
        $this->api('POST', 'blog/dc-cable-sizing/comments', $this->commentBody(['client_ip' => '198.51.100.30']))->assertCreated();

        foreach (range(1, 5) as $i) {
            $this->api('POST', 'blog/subscribe', ['email' => "r{$i}@example.test", 'client_ip' => '203.0.113.31'])->assertOk();
        }
        $this->api('POST', 'blog/subscribe', ['email' => 'r6@example.test', 'client_ip' => '203.0.113.31'])->assertStatus(429);

        foreach (range(1, 30) as $i) {
            $this->api('POST', 'blog/dc-cable-sizing/like', ['client_ip' => '203.0.113.32'])->assertOk();
        }
        $this->api('POST', 'blog/dc-cable-sizing/like', ['client_ip' => '203.0.113.32'])->assertStatus(429);

        $comment = $this->comment($this->post, 'Liked a lot');
        foreach (range(1, 20) as $i) {
            $this->api('POST', "blog/comments/{$comment->getKey()}/like", ['client_ip' => '203.0.113.33'])->assertOk();
        }
        $this->api('POST', "blog/comments/{$comment->getKey()}/like", ['client_ip' => '203.0.113.33'])->assertStatus(429);
    }

    public function test_another_companys_posts_comments_and_subscribers_are_out_of_reach(): void
    {
        [$other, $otherToken] = $this->makeSite('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        $theirPost = StorefrontBlogPost::query()->create(['title' => 'Theirs', 'slug' => 'theirs', 'content' => 'x', 'is_published' => true]);
        $theirComment = StorefrontBlogComment::query()->create([
            'storefront_blog_post_id' => $theirPost->getKey(), 'author_name' => 'Them', 'content' => 'Their comment', 'status' => 'approved',
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->api('GET', 'blog/theirs/comments')->assertNotFound();
        $this->api('POST', 'blog/theirs/comments', $this->commentBody())->assertNotFound();
        $this->api('POST', "blog/comments/{$theirComment->getKey()}/like")->assertNotFound();

        // The same address subscribes to both companies' blogs: two separate rows.
        $this->api('POST', 'blog/subscribe', ['email' => 'both@example.test'])->assertJsonPath('data.already_subscribed', false);
        $this->api('POST', 'blog/subscribe', ['email' => 'both@example.test'], $otherToken)->assertJsonPath('data.already_subscribed', false);

        $this->assertSame(1, StorefrontBlogSubscriber::query()->count());
        $this->assertSame(2, StorefrontBlogSubscriber::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, (int) StorefrontBlogComment::query()->withoutGlobalScopes()->whereKey($theirComment->getKey())->value('likes_count'));
    }

    // ------------------------------------------------------------ helpers

    /** @param  array<string, mixed>  $data */
    protected function api(string $method, string $uri, array $data = [], ?string $token = null): TestResponse
    {
        $headers = ['Authorization' => 'Bearer '.($token ?? $this->apiToken)];
        $response = strtoupper($method) === 'GET'
            ? $this->getJson('/api/v1/storefront/'.$uri, $headers)
            : $this->postJson('/api/v1/storefront/'.$uri, $data, $headers);

        // The API clears its company when the call ends; the test goes on as that company's admin.
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    /** @param  array<string, mixed>  $overrides */
    protected function commentBody(array $overrides = []): array
    {
        return array_merge(['author_name' => 'Rahim', 'content' => 'Good article.'], $overrides);
    }

    protected function article(string $slug): StorefrontBlogPost
    {
        return StorefrontBlogPost::query()->create(['title' => str($slug)->headline()->toString(), 'slug' => $slug, 'content' => 'Text.', 'is_published' => true]);
    }

    protected function comment(StorefrontBlogPost $post, string $content, string $status = StorefrontBlogComment::STATUS_APPROVED): StorefrontBlogComment
    {
        return StorefrontBlogComment::query()->create([
            'storefront_blog_post_id' => $post->getKey(),
            'author_name' => 'Visitor',
            'content' => $content,
            'status' => $status,
        ]);
    }

    /** @return array{0: Company, 1: string} */
    protected function makeSite(string $name, string $slug): array
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'domain' => $slug.'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $token];
    }
}
