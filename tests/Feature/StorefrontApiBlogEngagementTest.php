<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontBlogComments\Pages\ListStorefrontBlogComments;
use App\Filament\Resources\StorefrontBlogComments\StorefrontBlogCommentResource;
use App\Filament\Resources\StorefrontBlogPosts\Pages\EditStorefrontBlogPost;
use App\Filament\Resources\StorefrontBlogPosts\Pages\ListStorefrontBlogPosts;
use App\Filament\Resources\StorefrontBlogSubscribers\Pages\ListStorefrontBlogSubscribers;
use App\Filament\Resources\StorefrontBlogSubscribers\StorefrontBlogSubscriberResource;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What visitors do with the website's blog (Noor Solar move: likes, views, comments, comment likes, the newsletter) and
 * what staff do with it, plus scheduled articles.
 */
class StorefrontApiBlogEngagementTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private string $token;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Noor Solar Energy', 'slug' => 'noor-solar', 'domain' => 'noor.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'NSE', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'site_type' => StorefrontSetting::SITE_NEXTJS, 'is_published' => true, 'nextjs_site_enabled' => true]);
        [, $this->token] = CompanyApiKey::generate($this->company);
        app(CompanyContext::class)->set($this->company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    private function article(array $attributes = []): StorefrontBlogPost
    {
        // The counters are not fillable (only a visitor moves them), so a test sets them directly.
        $counters = array_intersect_key($attributes, ['likes_count' => 1, 'views_count' => 1]);
        $post = StorefrontBlogPost::query()->create(array_diff_key($attributes, $counters) + ['title' => 'Solar guide', 'slug' => 'solar-guide', 'content' => 'Some article text.', 'is_published' => true]);

        if ($counters !== []) {
            $post->forceFill($counters)->save();
        }

        return $post;
    }

    private function send(string $method, string $uri, array $body = []): TestResponse
    {
        $response = $this->json($method, $uri, $body, ['Authorization' => 'Bearer '.$this->token]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    // ------------------------------------------------------------ likes and views

    public function test_a_like_adds_one_and_an_unlike_takes_one_but_never_goes_below_zero(): void
    {
        $this->article();

        $this->send('POST', '/api/v1/storefront/blog/solar-guide/like', ['action' => 'like'])->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/like')->assertOk()->assertJsonPath('data.likes_count', 2);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/like', ['action' => 'unlike'])->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/like', ['action' => 'unlike']);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/like', ['action' => 'unlike'])->assertOk()->assertJsonPath('data.likes_count', 0);
    }

    public function test_a_view_adds_one(): void
    {
        $this->article(['views_count' => 5]);

        $this->send('POST', '/api/v1/storefront/blog/solar-guide/view')->assertOk()->assertJsonPath('data.views_count', 6);
        $this->assertSame(6, (int) StorefrontBlogPost::query()->value('views_count'));

        // A counter cannot be written through a form or a request: only a visitor moves it.
        $other = StorefrontBlogPost::query()->create(['title' => 'Other', 'slug' => 'other', 'content' => 'Text of the other article.', 'likes_count' => 99, 'views_count' => 99]);
        $this->assertSame([0, 0], [(int) $other->fresh()->likes_count, (int) $other->fresh()->views_count]);
    }

    public function test_only_a_live_post_takes_part(): void
    {
        $this->article(['slug' => 'draft', 'is_published' => false]);
        $this->article(['slug' => 'later', 'published_at' => now()->addDay()]);

        foreach (['draft', 'later', 'nothing-here'] as $slug) {
            $this->send('POST', "/api/v1/storefront/blog/{$slug}/like")->assertNotFound()->assertJsonPath('error', 'post_not_found');
            $this->send('POST', "/api/v1/storefront/blog/{$slug}/view")->assertNotFound();
            $this->send('POST', "/api/v1/storefront/blog/{$slug}/comments", ['author_name' => 'Ann', 'content' => 'Hello there'])->assertNotFound();
            $this->send('GET', "/api/v1/storefront/blog/{$slug}/engagement")->assertNotFound();
        }
    }

    // ------------------------------------------------------------ comments

    public function test_a_comment_is_shown_at_once_and_the_email_is_never_sent_back(): void
    {
        $post = $this->article();

        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', [
            'author_name' => 'Karim Hossain', 'author_email' => 'Karim@Example.test', 'company' => 'Karim Textile', 'content' => 'Very useful, thank you.',
        ])->assertCreated()
            ->assertJsonPath('data.author_name', 'Karim Hossain')
            ->assertJsonPath('data.company', 'Karim Textile')
            ->assertJsonPath('data.likes_count', 0)
            ->assertJsonMissingPath('data.author_email');

        $stored = StorefrontBlogComment::query()->sole();
        $this->assertSame(['approved', 'karim@example.test', $post->getKey()], [$stored->status, $stored->author_email, $stored->storefront_blog_post_id]);

        $engagement = $this->send('GET', '/api/v1/storefront/blog/solar-guide/engagement')->assertOk();
        $engagement->assertJsonPath('data.comments_count', 1)->assertJsonPath('data.comments.0.content', 'Very useful, thank you.');
        $this->assertStringNotContainsString('karim@example.test', (string) $engagement->getContent());
    }

    public function test_a_bad_comment_is_refused_with_the_reason(): void
    {
        $this->article();

        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'A', 'content' => 'ok text'])->assertUnprocessable()->assertJsonValidationErrors('author_name');
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Ann', 'content' => 'no'])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Ann', 'content' => str_repeat('x', 2001)])->assertUnprocessable();
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Ann', 'content' => 'fine text', 'author_email' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('author_email');

        $this->assertSame(0, StorefrontBlogComment::query()->count());
    }

    public function test_a_reply_answers_a_shown_comment_of_the_same_post(): void
    {
        $this->article();
        $this->article(['slug' => 'other-post', 'title' => 'Other']);
        $first = $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Karim', 'content' => 'First comment'])->json('data.id');
        $foreign = $this->send('POST', '/api/v1/storefront/blog/other-post/comments', ['author_name' => 'Other', 'content' => 'On another post'])->json('data.id');

        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Team', 'content' => 'A reply', 'parent_id' => $first])
            ->assertCreated()->assertJsonPath('data.parent_id', $first);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Team', 'content' => 'A reply', 'parent_id' => $foreign])
            ->assertUnprocessable()->assertJsonPath('error', 'parent_not_found');

        StorefrontBlogComment::query()->whereKey($first)->update(['status' => 'hidden']);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Team', 'content' => 'A reply', 'parent_id' => $first])
            ->assertUnprocessable();
    }

    public function test_a_hidden_comment_is_not_listed_and_a_comment_can_be_liked_and_unliked(): void
    {
        $this->article();
        $shown = $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Karim', 'content' => 'Nice one'])->json('data.id');
        $hidden = $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Spam', 'content' => 'Buy things'])->json('data.id');
        StorefrontBlogComment::query()->whereKey($hidden)->update(['status' => 'hidden']);

        $this->send('GET', '/api/v1/storefront/blog/solar-guide/engagement')->assertJsonPath('data.comments_count', 1)->assertJsonCount(1, 'data.comments');

        $this->send('POST', "/api/v1/storefront/blog/comments/{$shown}/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->send('POST', "/api/v1/storefront/blog/comments/{$shown}/like", ['action' => 'unlike'])->assertOk()->assertJsonPath('data.likes_count', 0);
        $this->send('POST', "/api/v1/storefront/blog/comments/{$shown}/like", ['action' => 'unlike'])->assertJsonPath('data.likes_count', 0);
        $this->send('POST', "/api/v1/storefront/blog/comments/{$hidden}/like")->assertNotFound()->assertJsonPath('error', 'comment_not_found');
    }

    public function test_the_post_answer_carries_the_counters(): void
    {
        $this->article(['likes_count' => 4, 'views_count' => 9]);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Karim', 'content' => 'Nice one']);

        $this->send('GET', '/api/v1/storefront/blog/solar-guide')->assertOk()
            ->assertJsonPath('data.likes_count', 4)
            ->assertJsonPath('data.views_count', 9)
            ->assertJsonPath('data.comments_count', 1);
    }

    public function test_comments_are_limited_per_visitor(): void
    {
        $this->article();

        foreach (range(1, 8) as $i) {
            $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Karim', 'content' => "Comment {$i}", 'client_ip' => '203.0.113.9'])->assertCreated();
        }

        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Karim', 'content' => 'One too many', 'client_ip' => '203.0.113.9'])->assertStatus(429);
        $this->send('POST', '/api/v1/storefront/blog/solar-guide/comments', ['author_name' => 'Other', 'content' => 'Another visitor', 'client_ip' => '203.0.113.10'])->assertCreated();
    }

    // ------------------------------------------------------------ the newsletter

    public function test_the_newsletter_takes_an_address_once_and_brings_back_one_staff_unsubscribed(): void
    {
        $this->send('POST', '/api/v1/storefront/blog/subscribe', ['email' => 'Reader@Example.test', 'locale' => 'bn'])
            ->assertCreated()->assertJsonPath('data.already_subscribed', false);
        $this->send('POST', '/api/v1/storefront/blog/subscribe', ['email' => 'reader@example.test'])
            ->assertOk()->assertJsonPath('data.already_subscribed', true);

        $subscriber = StorefrontBlogSubscriber::query()->sole();
        $this->assertSame(['reader@example.test', 'bn'], [$subscriber->email, $subscriber->locale]);

        $subscriber->forceFill(['unsubscribed_at' => now()])->save();
        $this->send('POST', '/api/v1/storefront/blog/subscribe', ['email' => 'reader@example.test', 'locale' => 'en'])
            ->assertOk()->assertJsonPath('data.already_subscribed', false);
        $this->assertTrue($subscriber->fresh()->isSubscribed());
        $this->assertSame(1, StorefrontBlogSubscriber::query()->count());
    }

    public function test_a_bad_address_or_language_is_refused_and_each_company_has_its_own_list(): void
    {
        $this->send('POST', '/api/v1/storefront/blog/subscribe', ['email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->send('POST', '/api/v1/storefront/blog/subscribe', ['email' => 'a@example.test', 'locale' => 'fr'])->assertUnprocessable();

        $this->send('POST', '/api/v1/storefront/blog/subscribe', ['email' => 'a@example.test'])->assertCreated();
        $other = Company::query()->create(['name' => 'Retail Co', 'slug' => 'retail', 'domain' => 'retail.example.test', 'domain_verified' => true, 'invoice_prefix' => 'RET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($other);
        $this->assertSame(0, StorefrontBlogSubscriber::query()->count());
        StorefrontBlogSubscriber::query()->create(['email' => 'a@example.test', 'locale' => 'en']);
        $this->assertSame(1, StorefrontBlogSubscriber::query()->count(), 'the same address may subscribe to another company');
    }

    public function test_the_endpoints_need_the_companys_key(): void
    {
        $this->article();

        $this->postJson('/api/v1/storefront/blog/solar-guide/like')->assertUnauthorized();
        $this->postJson('/api/v1/storefront/blog/subscribe', ['email' => 'a@example.test'])->assertUnauthorized();
    }

    // ------------------------------------------------------------ scheduled articles

    public function test_a_published_article_with_a_date_in_the_future_appears_on_that_date(): void
    {
        $this->travelTo(Carbon::parse('2030-01-01 10:00:00'));
        $this->article(['slug' => 'scheduled', 'title' => 'Scheduled', 'published_at' => '2030-01-15 06:00:00']);

        $this->send('GET', '/api/v1/storefront/blog')->assertOk()->assertJsonCount(0, 'data');
        $this->send('GET', '/api/v1/storefront/blog/scheduled')->assertNotFound();

        $this->travelTo(Carbon::parse('2030-01-15 06:01:00'));
        $this->send('GET', '/api/v1/storefront/blog')->assertJsonCount(1, 'data');
        $this->send('GET', '/api/v1/storefront/blog/scheduled')->assertOk();
    }

    public function test_the_blog_post_screen_shows_the_counters_and_marks_a_scheduled_article(): void
    {
        $post = $this->article(['likes_count' => 4, 'views_count' => 9]);
        $scheduled = $this->article(['slug' => 'later', 'title' => 'Later article', 'published_at' => now()->addWeek()]);

        $this->assertTrue($scheduled->isScheduled());
        $this->assertFalse($post->isScheduled());

        Livewire::actingAs($this->admin)->test(EditStorefrontBlogPost::class, ['record' => $post->getRouteKey()])
            ->assertFormSet(['likes_count' => 4, 'views_count' => 9]);

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogPosts::class)
            ->assertSee(__('Scheduled: appears on the website on this date'));
    }

    // ------------------------------------------------------------ staff screens

    public function test_staff_hide_and_show_comments_and_cannot_delete_or_edit_them(): void
    {
        $post = $this->article();
        $comment = StorefrontBlogComment::query()->create(['storefront_blog_post_id' => $post->getKey(), 'author_name' => 'Karim', 'content' => 'Nice one', 'status' => 'approved']);

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogComments::class)
            ->assertSee('Karim')
            ->assertSee('Nice one')
            ->callTableAction('hide', $comment);
        $this->assertSame('hidden', $comment->fresh()->status);

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogComments::class)
            ->callTableAction('show', $comment);
        $this->assertSame('approved', $comment->fresh()->status);

        $this->actingAs($this->admin);
        $this->assertFalse(StorefrontBlogCommentResource::canDelete($comment));
        $this->assertFalse(StorefrontBlogCommentResource::canEdit($comment));
        $this->assertFalse(StorefrontBlogCommentResource::canCreate());
    }

    public function test_staff_unsubscribe_resubscribe_and_export_the_subscribers(): void
    {
        $kept = StorefrontBlogSubscriber::query()->create(['email' => 'kept@example.test', 'locale' => 'bn']);
        $gone = StorefrontBlogSubscriber::query()->create(['email' => 'gone@example.test', 'locale' => 'en']);

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogSubscribers::class)
            ->assertSee('kept@example.test')
            ->callTableAction('unsubscribe', $gone);
        $this->assertFalse($gone->fresh()->isSubscribed());

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogSubscribers::class)
            ->callAction(TestAction::make('exportCsv')->table())
            ->assertFileDownloaded();

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogSubscribers::class)
            ->filterTable('subscribed', false)
            ->callTableAction('resubscribe', $gone);
        $this->assertTrue($gone->fresh()->isSubscribed());
        $this->assertSame(2, StorefrontBlogSubscriber::query()->subscribed()->count());

        $this->actingAs($this->admin);
        $this->assertFalse(StorefrontBlogSubscriberResource::canDelete($kept));
    }

    public function test_only_staff_who_manage_settings_open_the_blog_screens(): void
    {
        $outsider = User::factory()->create(['role' => 'staff', 'is_active' => true]);
        $this->actingAs($outsider);

        $this->assertFalse(StorefrontBlogCommentResource::canViewAny());
        $this->assertFalse(StorefrontBlogSubscriberResource::canViewAny());
        Livewire::actingAs($outsider)->test(ListStorefrontBlogComments::class)->assertForbidden();
    }
}
