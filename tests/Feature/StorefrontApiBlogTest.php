<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * GET /blog and /blog/{slug} (Noor Solar move, step 5c): published posts, newest first, a page at a time, with the tag
 * and search the old blog had, each text in the visitor's language.
 */
class StorefrontApiBlogTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeSite('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_blog_with_nothing_published_is_an_empty_page(): void
    {
        StorefrontBlogPost::query()->create(['title' => 'Draft', 'slug' => 'draft', 'content' => 'Not yet.']);

        $json = $this->api('blog')->assertOk()->json();

        $this->assertSame([], $json['data']);
        $this->assertSame(['current_page' => 1, 'last_page' => 1, 'per_page' => 9, 'total' => 0], $json['meta']);
    }

    public function test_the_blog_needs_the_company_key(): void
    {
        StorefrontBlogPost::query()->create(['title' => 'Live', 'slug' => 'live', 'content' => 'Text.', 'is_published' => true]);

        $this->getJson('/api/v1/storefront/blog')->assertUnauthorized();
        $this->getJson('/api/v1/storefront/blog/live')->assertUnauthorized();
    }

    public function test_the_newest_post_comes_first_whatever_order_they_were_saved_in(): void
    {
        $this->article('Oldest', '2026-01-10');
        $this->article('Newest', '2026-03-01');
        $this->article('Middle', '2026-02-01');
        $this->article('Same day, saved later', '2026-03-01');
        StorefrontBlogPost::query()->create(['title' => 'Draft', 'slug' => 'draft', 'content' => 'x', 'is_published' => false]);
        $this->article('Deleted', '2026-04-01')->delete();

        $titles = array_column($this->api('blog')->json('data'), 'title');

        $this->assertSame(['Same day, saved later', 'Newest', 'Middle', 'Oldest'], $titles);
    }

    public function test_a_card_has_what_the_blog_list_shows_and_no_article_text(): void
    {
        $cover = app(CompanyStorageService::class)->publicDirectory($this->company, 'storefront/blog').'/dc-cable.webp';

        $this->article('DC cable sizing', '2026-02-01', [
            'excerpt' => 'Two checks decide the cable size.',
            'content' => str_repeat('word ', 450),
            'cover_image' => $cover,
            'cover_alt' => 'A DC cable on a roof',
            'tags' => 'dc cable, voltage drop , ,rooftop',
            'author_name' => 'Noor Solar Engineering Team',
        ]);

        $card = $this->api('blog')->json('data.0');

        $this->assertSame(
            ['id', 'slug', 'title', 'excerpt', 'cover_image_url', 'cover_alt', 'tags', 'author_name', 'published_at', 'reading_minutes', 'has_bangla', 'likes_count', 'views_count', 'comments_count'],
            array_keys($card),
        );
        $this->assertSame(['dc cable', 'voltage drop', 'rooftop'], $card['tags']);
        $this->assertStringContainsString('dc-cable.webp', $card['cover_image_url']);
        $this->assertSame(3, $card['reading_minutes'], '450 words at 200 a minute');
        $this->assertStringStartsWith('2026-02-01T', $card['published_at']);
        $this->assertSame('Noor Solar Engineering Team', $card['author_name']);
    }

    public function test_a_short_post_takes_one_minute_and_an_empty_cover_is_null(): void
    {
        $this->article('Short', '2026-02-01', ['content' => 'Just a few words here.']);

        $card = $this->api('blog')->json('data.0');

        $this->assertSame(1, $card['reading_minutes']);
        $this->assertNull($card['cover_image_url']);
        $this->assertNull($card['cover_alt']);
        $this->assertNull($card['excerpt']);
        $this->assertSame([], $card['tags']);
    }

    public function test_the_blog_comes_a_page_at_a_time(): void
    {
        foreach (range(1, 11) as $day) {
            $this->article('Post '.$day, '2026-01-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT));
        }

        $first = $this->api('blog')->json();
        $this->assertCount(9, $first['data']);
        $this->assertSame('Post 11', $first['data'][0]['title']);
        $this->assertSame(['current_page' => 1, 'last_page' => 2, 'per_page' => 9, 'total' => 11], $first['meta']);

        $second = $this->api('blog', '?page=2')->json();
        $this->assertSame(['Post 2', 'Post 1'], array_column($second['data'], 'title'));

        $small = $this->api('blog', '?per_page=4&page=3')->json();
        $this->assertSame(['Post 3', 'Post 2', 'Post 1'], array_column($small['data'], 'title'));
        $this->assertSame(3, $small['meta']['last_page']);

        $this->assertSame(50, $this->api('blog', '?per_page=5000')->json('meta.per_page'));
        $this->assertSame(1, $this->api('blog', '?per_page=0')->json('meta.per_page'));
    }

    public function test_a_tag_lists_only_its_posts_in_either_language_and_ignores_case(): void
    {
        $this->article('Inverters', '2026-01-03', ['tags' => 'Inverters, B2B', 'translations' => ['tags' => ['bn' => 'ইনভার্টার, বি২বি']]]);
        $this->article('Batteries', '2026-01-02', ['tags' => 'storage']);
        $this->article('No tags', '2026-01-01');

        $this->assertSame(['Inverters'], array_column($this->api('blog', '?tag=inverters')->json('data'), 'title'));
        $this->assertSame(['Inverters'], array_column($this->api('blog', '?tag='.rawurlencode('ইনভার্টার'))->json('data'), 'title'));
        $this->assertSame([], $this->api('blog', '?tag=nothing')->json('data'));
        $this->assertSame(1, $this->api('blog', '?tag=B2B')->json('meta.total'));
    }

    public function test_a_percent_sign_or_underscore_in_a_search_is_text_not_a_wildcard(): void
    {
        $this->article('Plain', '2026-01-02', ['tags' => 'solar']);
        $this->article('Ninety', '2026-01-01', ['content' => 'Efficiency is 90% at best', 'tags' => 'a_b']);

        $this->assertSame(['Ninety'], array_column($this->api('blog', '?q='.rawurlencode('90%'))->json('data'), 'title'));
        $this->assertSame(['Ninety'], array_column($this->api('blog', '?tag=a_b')->json('data'), 'title'));
        $this->assertSame([], $this->api('blog', '?tag=%25')->json('data'), 'a lone % must not match every tag');
        $this->assertSame(['Ninety'], array_column($this->api('blog', '?tag=_')->json('data'), 'title'), 'a lone _ is an underscore, not any character');
    }

    public function test_a_search_looks_in_the_title_summary_text_and_tags_in_both_languages(): void
    {
        $this->article('Cable guide', '2026-01-05', ['content' => 'Voltage drop is explained here.']);
        $this->article('Panel guide', '2026-01-04', ['excerpt' => 'Choosing TOPCon panels']);
        $this->article('Battery guide', '2026-01-03', ['tags' => 'lifepo4']);
        $this->article('Inverter guide', '2026-01-02', ['translations' => ['content' => ['bn' => 'ইনভার্টারের তাপমাত্রা ডিরেটিং']]]);
        $this->article('Other', '2026-01-01');

        $this->assertSame(['Cable guide'], array_column($this->api('blog', '?q=voltage')->json('data'), 'title'));
        $this->assertSame(['Panel guide'], array_column($this->api('blog', '?q=topcon')->json('data'), 'title'));
        $this->assertSame(['Battery guide'], array_column($this->api('blog', '?q=LiFePO4')->json('data'), 'title'));
        $this->assertSame(['Inverter guide'], array_column($this->api('blog', '?q='.rawurlencode('ডিরেটিং'))->json('data'), 'title'));
        $this->assertSame(4, $this->api('blog', '?q=guide')->json('meta.total'), 'four titles hold "guide"');
        $this->assertSame(5, $this->api('blog', '?q=')->json('meta.total'), 'an empty search is no search');
    }

    public function test_the_blog_comes_in_the_visitors_language_with_the_english_as_fallback(): void
    {
        $this->article('DC cable sizing', '2026-02-01', [
            'excerpt' => 'Two checks.',
            'tags' => 'dc cable, rooftop',
            'translations' => [
                'title' => ['bn' => 'ডিসি কেবল সাইজিং'],
                'tags' => ['bn' => 'ডিসি কেবল, ছাদ'],
            ],
        ]);

        $english = $this->api('blog')->json('data.0');
        $this->assertSame('DC cable sizing', $english['title']);
        $this->assertSame(['dc cable', 'rooftop'], $english['tags']);

        $bangla = $this->api('blog', '?lang=bn')->json('data.0');
        $this->assertSame('ডিসি কেবল সাইজিং', $bangla['title']);
        $this->assertSame(['ডিসি কেবল', 'ছাদ'], $bangla['tags']);
        $this->assertSame('Two checks.', $bangla['excerpt'], 'no Bangla summary was written: the English shows');
    }

    public function test_an_article_opens_by_its_slug_with_its_markdown_and_seo_text(): void
    {
        $this->article('DC cable sizing', '2026-02-01', [
            'slug' => 'dc-cable-sizing',
            'excerpt' => 'Two checks decide the size.',
            'content' => "## Why\n\nA **thin** cable costs you.\n\n| a | b |\n|---|---|\n| 1 | 2 |",
            'meta_title' => 'DC cable sizing guide',
            'meta_description' => 'How to size DC cable.',
            'translations' => [
                'content' => ['bn' => "## কেন\n\nপাতলা কেবল ক্ষতি করে।"],
                'meta_title' => ['bn' => 'ডিসি কেবল সাইজিং গাইড'],
            ],
        ]);

        $english = $this->api('blog/dc-cable-sizing')->assertOk()->json('data');
        $this->assertStringContainsString('A **thin** cable costs you.', $english['content_markdown']);
        $this->assertStringContainsString('|---|---|', $english['content_markdown']);
        $this->assertSame('DC cable sizing guide', $english['meta_title']);
        $this->assertSame('How to size DC cable.', $english['meta_description']);
        $this->assertTrue($english['has_bangla']);
        $this->assertNotNull($english['updated_at']);
        $this->assertSame('dc-cable-sizing', $english['slug']);

        $bangla = $this->api('blog/dc-cable-sizing', '?lang=bn')->json('data');
        $this->assertSame("## কেন\n\nপাতলা কেবল ক্ষতি করে।", $bangla['content_markdown']);
        $this->assertSame('ডিসি কেবল সাইজিং গাইড', $bangla['meta_title']);
        $this->assertSame('How to size DC cable.', $bangla['meta_description'], 'no Bangla description: the English shows');
    }

    public function test_the_seo_text_falls_back_to_the_title_and_the_summary_and_an_english_only_post_says_so(): void
    {
        $this->article('Plain post', '2026-02-01', ['slug' => 'plain-post', 'excerpt' => 'The summary.']);

        $data = $this->api('blog/plain-post')->json('data');

        $this->assertSame('Plain post', $data['meta_title']);
        $this->assertSame('The summary.', $data['meta_description']);
        $this->assertFalse($data['has_bangla']);

        $this->article('No summary', '2026-02-02', ['slug' => 'no-summary']);
        $this->assertNull($this->api('blog/no-summary')->json('data.meta_description'));
    }

    public function test_a_card_says_whether_the_post_has_a_bangla_version_so_a_list_can_link_the_right_languages(): void
    {
        $this->article('English only', '2026-02-01', ['slug' => 'english-only']);
        $this->article('With Bangla title', '2026-02-02', ['slug' => 'bangla-title', 'translations' => ['title' => ['bn' => 'বাংলা শিরোনাম']]]);
        $this->article('With Bangla text', '2026-02-03', ['slug' => 'bangla-text', 'translations' => ['content' => ['bn' => 'বাংলা লেখা']]]);

        $cards = collect($this->api('blog')->json('data'))->keyBy('slug');

        $this->assertFalse($cards['english-only']['has_bangla']);
        $this->assertTrue($cards['bangla-title']['has_bangla']);
        $this->assertTrue($cards['bangla-text']['has_bangla']);
        $this->assertSame($cards['bangla-title']['has_bangla'], $this->api('blog/bangla-title')->json('data.has_bangla'), 'the card and the post agree');
    }

    public function test_an_article_comes_with_the_three_newest_other_articles(): void
    {
        foreach (range(1, 5) as $n) {
            $this->article('Post '.$n, '2026-01-0'.$n, ['slug' => 'post-'.$n]);
        }

        $json = $this->api('blog/post-4')->json();

        $this->assertSame(['Post 5', 'Post 3', 'Post 2'], array_column($json['related'], 'title'));
        $this->assertArrayNotHasKey('content_markdown', $json['related'][0]);
    }

    public function test_an_article_that_is_a_draft_deleted_unknown_or_another_companys_is_not_found(): void
    {
        StorefrontBlogPost::query()->create(['title' => 'Draft', 'slug' => 'draft-post', 'content' => 'x']);
        $this->article('Gone', '2026-01-01', ['slug' => 'gone-post'])->delete();

        [$other] = $this->makeSite('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        StorefrontBlogPost::query()->create(['title' => 'Theirs', 'slug' => 'theirs-post', 'content' => 'x', 'is_published' => true]);
        app(CompanyContext::class)->set($this->company);

        foreach (['draft-post', 'gone-post', 'missing-post', 'theirs-post'] as $slug) {
            $this->api('blog/'.$slug)->assertNotFound()->assertJson(['ok' => false, 'error' => 'post_not_found']);
        }
    }

    public function test_another_companys_posts_never_show_and_two_companies_can_share_an_address(): void
    {
        $this->article('Mine', '2026-01-01', ['slug' => 'rooftop-guide']);

        [$other, $otherToken] = $this->makeSite('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        StorefrontBlogPost::query()->create(['title' => 'Theirs', 'slug' => 'rooftop-guide', 'content' => 'x', 'is_published' => true]);
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(['Mine'], array_column($this->api('blog')->json('data'), 'title'));
        $this->assertSame(['Theirs'], array_column($this->api('blog', '', $otherToken)->json('data'), 'title'));
        $this->assertSame('Mine', $this->api('blog/rooftop-guide')->json('data.title'));
        $this->assertSame('Theirs', $this->api('blog/rooftop-guide', '', $otherToken)->json('data.title'));
        $this->assertSame([], $this->api('blog/rooftop-guide')->json('related'), 'the other company\'s post is not "related"');
    }

    // ------------------------------------------------------------ helpers

    /** @param  array<string, mixed>  $attributes */
    protected function article(string $title, string $date, array $attributes = []): StorefrontBlogPost
    {
        return StorefrontBlogPost::query()->create($attributes + [
            'title' => $title,
            'slug' => Str::slug($title).'-'.substr(md5($title.$date), 0, 6),
            'content' => 'Some text of the article.',
            'is_published' => true,
            'published_at' => $date.' 09:00:00',
        ]);
    }

    protected function api(string $path, string $query = '', ?string $token = null): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/'.$path.$query, ['Authorization' => 'Bearer '.($token ?? $this->apiToken)]);
        app(CompanyContext::class)->set($this->company);

        return $response;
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
