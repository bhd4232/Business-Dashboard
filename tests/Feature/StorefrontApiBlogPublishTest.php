<?php

namespace Tests\Feature;

use App\Jobs\DispatchWebsiteWebhookJob;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /api/v1/blog/articles (Noor Solar move, step 5c): the daily article automation publishes the article files it
 * already had, with a "Blog publishing" key of its own.
 */
class StorefrontApiBlogPublishTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $publishToken;

    protected string $websiteToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        [, $this->publishToken] = CompanyApiKey::generate($this->company, 'GitHub articles', null, CompanyApiKey::SCOPE_BLOG_PUBLISH);
        [, $this->websiteToken] = CompanyApiKey::generate($this->company, 'Website');
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_valid_article_is_published_at_once_with_its_bangla_version(): void
    {
        $response = $this->publish($this->article())->assertCreated();

        $post = StorefrontBlogPost::query()->sole();

        $response->assertJson(['ok' => true, 'id' => $post->getKey(), 'slug' => 'commercial-dc-cable-sizing-bangladesh']);
        $this->assertSame($this->company->getKey(), $post->company_id);
        $this->assertTrue($post->is_published);
        $this->assertEqualsWithDelta(now()->timestamp, $post->published_at->timestamp, 5);
        $this->assertSame('DC cable sizing for commercial rooftops', $post->title);
        $this->assertSame('বাণিজ্যিক ছাদে ডিসি কেবল সাইজিং', $post->translationFor('title', 'bn'));
        $this->assertSame(rtrim(str_repeat('বাংলা ', 400)), $post->translationFor('content', 'bn'), 'the request trims the end of a text, as for every form');
        $this->assertSame('dc cable, voltage drop', $post->tags);
        $this->assertSame('ডিসি কেবল', $post->translationFor('tags', 'bn'));
        $this->assertNull($post->translationFor('meta_title', 'bn'), 'a Bangla field that was not sent stays empty');
        $this->assertNull($post->author_name, 'the website prints its own default author when none is sent');
        $this->assertNull($post->cover_image);
    }

    public function test_the_published_article_shows_on_the_website_api(): void
    {
        $this->publish($this->article(['authorName' => 'Noor Solar Engineering Team', 'coverImage' => 'https://cdn.example.test/cover.webp']))->assertCreated();

        $list = $this->getJson('/api/v1/storefront/blog?lang=bn', ['Authorization' => 'Bearer '.$this->websiteToken])->assertOk();

        $this->assertSame('বাণিজ্যিক ছাদে ডিসি কেবল সাইজিং', $list->json('data.0.title'));
        $this->assertSame('https://cdn.example.test/cover.webp', $list->json('data.0.cover_image_url'));
        $this->assertSame('Noor Solar Engineering Team', $list->json('data.0.author_name'));
    }

    public function test_an_address_that_is_taken_is_a_409_and_nothing_changes(): void
    {
        $this->publish($this->article())->assertCreated();

        $this->publish($this->article(['title' => 'A different title']))
            ->assertStatus(409)
            ->assertJson(['ok' => false, 'error' => 'slug_taken', 'slug' => 'commercial-dc-cable-sizing-bangladesh']);

        $this->assertSame(1, StorefrontBlogPost::query()->count());
        $this->assertSame('DC cable sizing for commercial rooftops', StorefrontBlogPost::query()->sole()->title);
    }

    public function test_an_address_held_by_a_post_in_trash_is_taken_too(): void
    {
        $this->publish($this->article())->assertCreated();
        StorefrontBlogPost::query()->sole()->delete();

        $this->publish($this->article())->assertStatus(409)->assertJsonPath('error', 'slug_taken');

        $this->assertSame(0, StorefrontBlogPost::query()->count());
        $this->assertSame(1, StorefrontBlogPost::query()->onlyTrashed()->count());
    }

    public function test_two_companies_can_publish_the_same_address(): void
    {
        $this->publish($this->article())->assertCreated();

        $other = $this->makeCompany('Other Co', 'other-co');
        [, $otherToken] = CompanyApiKey::generate($other, 'GitHub articles', null, CompanyApiKey::SCOPE_BLOG_PUBLISH);

        $this->publish($this->article(), $otherToken)->assertCreated();

        $this->assertSame(2, StorefrontBlogPost::query()->withoutGlobalScopes()->count());
        $this->assertSame($other->getKey(), StorefrontBlogPost::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->sole()->company_id);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function badArticles(): array
    {
        return [
            'no slug' => [['slug' => null], 'slug'],
            'slug with capitals' => [['slug' => 'Commercial-Dc-Cable-Sizing'], 'slug'],
            'slug with spaces' => [['slug' => 'commercial dc cable sizing'], 'slug'],
            'slug too short' => [['slug' => 'short'], 'slug'],
            'slug too long' => [['slug' => str_repeat('a', 121)], 'slug'],
            'title too short' => [['title' => 'ab'], 'title'],
            'no Bangla title' => [['titleBn' => null], 'titleBn'],
            'summary too short' => [['excerpt' => 'Too short.'], 'excerpt'],
            'summary too long' => [['excerpt' => str_repeat('x', 401)], 'excerpt'],
            'no Bangla summary' => [['excerptBn' => null], 'excerptBn'],
            'text too short' => [['content' => str_repeat('x', 1999)], 'content'],
            'no Bangla text' => [['contentBn' => null], 'contentBn'],
            'Bangla text too short' => [['contentBn' => 'ছোট'], 'contentBn'],
            'cover is not a web address' => [['coverImage' => 'javascript:alert(1)'], 'coverImage'],
            'cover is a path' => [['coverImage' => '/uploads/blog/a.webp'], 'coverImage'],
            'tags too long' => [['tags' => str_repeat('t', 201)], 'tags'],
            'author too long' => [['authorName' => str_repeat('a', 101)], 'authorName'],
            'description too long' => [['metaDescription' => str_repeat('d', 301)], 'metaDescription'],
        ];
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('badArticles')]
    public function test_an_article_that_breaks_a_rule_is_refused_and_nothing_is_saved(array $change, string $field): void
    {
        $this->publish($this->article($change))
            ->assertStatus(422)
            ->assertJsonValidationErrors($field);

        $this->assertSame(0, StorefrontBlogPost::query()->withTrashed()->count());
    }

    public function test_the_key_is_needed_and_only_a_blog_publishing_key_publishes(): void
    {
        $this->postJson('/api/v1/blog/articles', $this->article())->assertUnauthorized();

        $this->publish($this->article(), $this->websiteToken)
            ->assertForbidden()
            ->assertJsonPath('error', 'wrong_key_scope');

        $this->publish($this->article(), 'not-a-real-key')->assertUnauthorized();

        $this->assertSame(0, StorefrontBlogPost::query()->count());
    }

    public function test_a_blog_publishing_key_opens_nothing_else(): void
    {
        foreach (['/api/v1/storefront/blog', '/api/v1/storefront/site', '/api/v1/storefront/products'] as $path) {
            $this->getJson($path, ['Authorization' => 'Bearer '.$this->publishToken])
                ->assertForbidden()
                ->assertJsonPath('error', 'wrong_key_scope');
        }
    }

    public function test_a_revoked_key_publishes_nothing(): void
    {
        CompanyApiKey::query()->withoutGlobalScopes()->where('scope', CompanyApiKey::SCOPE_BLOG_PUBLISH)->update(['revoked_at' => now()]);

        $this->publish($this->article())->assertUnauthorized();

        $this->assertSame(0, StorefrontBlogPost::query()->count());
    }

    public function test_publishing_tells_the_website_to_refresh(): void
    {
        Queue::fake();
        StorefrontSetting::query()->where('company_id', $this->company->getKey())->firstOrFail()->update([
            'website_api_credentials' => ['webhook_url' => 'https://site.example.test/api/erp/webhook', 'webhook_secret' => 'secret', 'is_enabled' => true],
        ]);
        Cache::flush();

        $this->publish($this->article())->assertCreated();

        Queue::assertPushed(DispatchWebsiteWebhookJob::class, fn (DispatchWebsiteWebhookJob $job): bool => $job->event === 'storefront.updated');
    }

    public function test_the_old_article_files_are_accepted_as_they_are(): void
    {
        // The shape of articles/queue/*.json of the website repository: camel-case names, nothing else.
        $file = [
            'slug' => 'hybrid-solar-inverter-sizing-guide-bangladesh',
            'title' => 'Hybrid Solar Inverter Sizing Guide for Bangladesh',
            'titleBn' => 'বাংলাদেশের জন্য হাইব্রিড সোলার ইনভার্টার সাইজিং গাইড',
            'excerpt' => str_repeat('A short summary of the article. ', 3),
            'excerptBn' => str_repeat('নিবন্ধের একটি ছোট সারাংশ। ', 5),
            'content' => str_repeat("## Heading\n\nParagraph text of the article.\n\n", 60),
            'contentBn' => str_repeat("## শিরোনাম\n\nনিবন্ধের অনুচ্ছেদ।\n\n", 70),
            'tags' => 'hybrid inverter, sizing',
            'tagsBn' => 'হাইব্রিড ইনভার্টার, সাইজিং',
            'metaTitle' => 'Hybrid inverter sizing',
            'metaTitleBn' => 'হাইব্রিড ইনভার্টার সাইজিং',
            'metaDescription' => 'How to size a hybrid inverter.',
            'metaDescriptionBn' => 'হাইব্রিড ইনভার্টার কীভাবে সাইজ করবেন।',
        ];

        $this->publish($file)->assertCreated();

        $post = StorefrontBlogPost::query()->sole();
        $this->assertSame('hybrid inverter, sizing', $post->tags);
        $this->assertSame('হাইব্রিড ইনভার্টার সাইজিং', $post->translationFor('meta_title', 'bn'));
        $this->assertSame('How to size a hybrid inverter.', $post->meta_description);
    }

    // ------------------------------------------------------------ helpers

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    protected function article(array $change = []): array
    {
        return array_filter($change + [
            'slug' => 'commercial-dc-cable-sizing-bangladesh',
            'title' => 'DC cable sizing for commercial rooftops',
            'titleBn' => 'বাণিজ্যিক ছাদে ডিসি কেবল সাইজিং',
            'excerpt' => 'Undersized DC cable silently burns part of a commercial rooftop plant\'s yield every year.',
            'excerptBn' => 'ছোট সাইজের ডিসি কেবল প্রতি বছর বাণিজ্যিক ছাদ প্ল্যান্টের উৎপাদনের একটি অংশ নীরবে পুড়িয়ে দেয়।',
            'content' => str_repeat('Size every DC cable with two checks. ', 70),
            'contentBn' => str_repeat('বাংলা ', 400),
            'tags' => 'dc cable, voltage drop',
            'tagsBn' => 'ডিসি কেবল',
        ], fn (mixed $value): bool => $value !== null);
    }

    /** @param  array<string, mixed>  $body */
    protected function publish(array $body, ?string $token = null): TestResponse
    {
        $response = $this->postJson('/api/v1/blog/articles', $body, ['Authorization' => 'Bearer '.($token ?? $this->publishToken)]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function makeCompany(string $name, string $slug): Company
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

        return $company->fresh();
    }
}
