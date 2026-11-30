<?php

namespace Tests\Feature;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontBlogPosts\Pages\CreateStorefrontBlogPost;
use App\Filament\Resources\StorefrontBlogPosts\Pages\EditStorefrontBlogPost;
use App\Filament\Resources\StorefrontBlogPosts\Pages\ListStorefrontBlogPosts;
use App\Filament\Resources\StorefrontBlogPosts\StorefrontBlogPostResource;
use App\Models\Company;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Filament\Forms\Components\MarkdownEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The blog post screen (Noor Solar move, step 5c): Markdown text with its own Bangla version, a cover picture, tags,
 * search-engine text, and a Published switch with the date the website prints.
 */
class WebsiteBlogPostsFormTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Noor Solar Energy',
            'slug' => 'noor-solar',
            'domain' => 'noor.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'NSE',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ])->fresh();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin);
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_post_is_saved_as_a_draft_with_its_markdown_bangla_version_and_cover(): void
    {
        Storage::fake('public');

        Livewire::test(CreateStorefrontBlogPost::class)
            ->assertSet('data.is_published', false)
            ->fillForm(['title' => 'DC Cable Sizing Guide'])
            ->assertSet('data.slug', 'dc-cable-sizing-guide')
            ->fillForm([
                'excerpt' => 'Two checks decide the size.',
                'content' => "## Why\n\nA **thin** cable costs you.",
                'cover_image' => [UploadedFile::fake()->image('cable.jpg', 1200, 630)],
                'tags' => 'dc cable, rooftop',
                'author_name' => 'Noor Solar Engineering Team',
                'meta_title' => 'DC cable sizing guide',
                'translations' => [
                    'title' => ['bn' => 'ডিসি কেবল সাইজিং গাইড'],
                    'content' => ['bn' => "## কেন\n\nপাতলা কেবল ক্ষতি করে।"],
                    'tags' => ['bn' => 'ডিসি কেবল, ছাদ'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $post = StorefrontBlogPost::query()->firstOrFail();

        $this->assertSame($this->company->getKey(), $post->company_id);
        $this->assertFalse($post->is_published);
        $this->assertNull($post->published_at, 'a draft has no publish date');
        $this->assertSame("## Why\n\nA **thin** cable costs you.", $post->content);
        $this->assertSame("## কেন\n\nপাতলা কেবল ক্ষতি করে।", $post->translationFor('content', 'bn'));
        $this->assertSame('ডিসি কেবল, ছাদ', $post->translationFor('tags', 'bn'));
        $this->assertNull($post->translationFor('excerpt', 'bn'));
        $this->assertStringContainsString('storefront/blog', $post->cover_image);
        $this->assertTrue(Storage::disk('public')->exists($post->cover_image));
    }

    public function test_publishing_fills_the_date_and_a_date_that_was_set_is_kept(): void
    {
        Livewire::test(CreateStorefrontBlogPost::class)
            ->fillForm(['title' => 'Now', 'slug' => 'now', 'content' => 'Text of the post.', 'is_published' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $now = StorefrontBlogPost::query()->where('slug', 'now')->firstOrFail();
        $this->assertTrue($now->is_published);
        $this->assertEqualsWithDelta(now()->timestamp, $now->published_at->timestamp, 5);

        Livewire::test(CreateStorefrontBlogPost::class)
            ->fillForm(['title' => 'Earlier', 'slug' => 'earlier', 'content' => 'Text of the post.', 'is_published' => true, 'published_at' => '2026-01-15 10:30:00'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-01-15', StorefrontBlogPost::query()->where('slug', 'earlier')->firstOrFail()->published_at->format('Y-m-d'));
    }

    public function test_publishing_a_draft_later_gives_it_the_date_of_that_moment(): void
    {
        $post = StorefrontBlogPost::query()->create(['title' => 'Draft', 'slug' => 'draft-post', 'content' => 'Text of the post.']);

        $this->assertNull($post->published_at);

        Livewire::test(EditStorefrontBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['is_published' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsWithDelta(now()->timestamp, $post->fresh()->published_at->timestamp, 5);
    }

    public function test_a_post_needs_a_title_an_address_and_some_text(): void
    {
        Livewire::test(CreateStorefrontBlogPost::class)
            ->fillForm(['title' => '', 'slug' => '', 'content' => ''])
            ->call('create')
            ->assertHasFormErrors(['title' => 'required', 'slug' => 'required', 'content' => 'required']);

        Livewire::test(CreateStorefrontBlogPost::class)
            ->fillForm(['title' => 'Short', 'slug' => 'short-post', 'content' => 'tiny'])
            ->call('create')
            ->assertHasFormErrors(['content' => 'min']);

        $this->assertSame(0, StorefrontBlogPost::query()->count());
    }

    public function test_the_address_is_english_letters_numbers_and_hyphens_and_used_once_per_company(): void
    {
        foreach (['has space', 'পাতা', 'a/b'] as $slug) {
            Livewire::test(CreateStorefrontBlogPost::class)
                ->fillForm(['title' => 'Post', 'slug' => $slug, 'content' => 'Text of the post.'])
                ->call('create')
                ->assertHasFormErrors(['slug' => 'regex']);
        }

        $first = StorefrontBlogPost::query()->create(['title' => 'First', 'slug' => 'solar-guide', 'content' => 'Text of the post.']);

        Livewire::test(CreateStorefrontBlogPost::class)
            ->fillForm(['title' => 'Second', 'slug' => 'solar-guide', 'content' => 'Text of the post.'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);

        $first->delete();

        Livewire::test(CreateStorefrontBlogPost::class)
            ->fillForm(['title' => 'Second', 'slug' => 'solar-guide', 'content' => 'Text of the post.'])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);

        $this->assertSame(0, StorefrontBlogPost::query()->count());
    }

    public function test_the_bangla_text_box_is_a_markdown_box_like_the_english_one_and_has_no_file_button(): void
    {
        $page = Livewire::test(CreateStorefrontBlogPost::class);

        foreach (['content', 'translations.content.bn'] as $name) {
            $field = $page->instance()->getSchema('form')->getFlatFields(withHidden: true)[$name];

            $this->assertInstanceOf(MarkdownEditor::class, $field, $name);
            $this->assertNotContains('attachFiles', collect($field->getToolbarButtons())->flatten()->all(), $name.' must not offer "attach files"');
        }

        $this->assertNotContains('attachFiles', collect(BanglaCompanion::markdownToolbar())->flatten()->all());
    }

    public function test_the_ai_icon_translates_the_article_text_only_when_it_is_clicked(): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => "## কেন\n\nপাতলা কেবল।"]]]]));
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'nextjs_site_domain' => 'noor.example.test',
            'translation_credentials' => ['api_key' => 'key-a'],
        ]);

        $page = Livewire::test(CreateStorefrontBlogPost::class)
            ->fillForm(['title' => 'Cable guide', 'content' => "## Why\n\nA thin cable."])
            ->assertSet('data.translations.content.bn', null);

        Http::assertNothingSent();

        $page->callFormComponentAction('translations.content.bn', 'translateToBanglaContent')
            ->assertSet('data.translations.content.bn', "## কেন\n\nপাতলা কেবল।")
            ->assertSet('data.translations.title.bn', null);
    }

    public function test_editing_keeps_the_address_the_bangla_text_and_the_date(): void
    {
        $post = StorefrontBlogPost::query()->create([
            'title' => 'Old title',
            'slug' => 'old-title',
            'content' => 'Old text of the post.',
            'is_published' => true,
            'published_at' => '2026-01-15 10:30:00',
            'translations' => ['content' => ['bn' => 'পুরনো লেখা']],
        ]);

        Livewire::test(EditStorefrontBlogPost::class, ['record' => $post->getRouteKey()])
            ->assertSet('data.slug', 'old-title')
            ->assertSet('data.translations.content.bn', 'পুরনো লেখা')
            ->fillForm(['excerpt' => 'Now with a summary.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $post->refresh();

        $this->assertSame('old-title', $post->slug);
        $this->assertSame('Now with a summary.', $post->excerpt);
        $this->assertSame('2026-01-15', $post->published_at->format('Y-m-d'));
        $this->assertSame('পুরনো লেখা', $post->translationFor('content', 'bn'));
    }

    public function test_the_delete_button_asks_for_the_title_and_the_post_goes_to_trash(): void
    {
        $post = StorefrontBlogPost::query()->create(['title' => 'Cable guide', 'slug' => 'cable-guide', 'content' => 'Text of the post.']);

        Livewire::test(EditStorefrontBlogPost::class, ['record' => $post->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'wrong'])
            ->assertHasActionErrors(['confirmation']);

        $this->assertNotSoftDeleted($post);

        Livewire::test(EditStorefrontBlogPost::class, ['record' => $post->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Cable guide'])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($post);
    }

    public function test_a_settings_manager_edits_but_only_a_super_admin_deletes(): void
    {
        $resource = StorefrontBlogPostResource::class;

        $this->actingAs(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));
        $this->assertFalse($resource::canViewAny());

        UserRole::query()->create(['name' => 'Ops', 'slug' => 'ops_manager', 'permissions' => ['settings.manage'], 'is_active' => true]);
        $manager = User::factory()->create(['role' => 'ops_manager', 'is_active' => true]);
        $manager->companies()->attach($this->company, ['role' => 'ops_manager', 'is_default' => true]);

        $this->actingAs($manager);
        $this->assertTrue($resource::canViewAny());
        $this->assertTrue($resource::canCreate());
        $this->assertFalse($resource::canDeleteAny());
        $this->assertFalse($resource::canForceDeleteAny());

        $this->actingAs($this->admin);
        $this->assertTrue($resource::canDeleteAny());
        $this->assertTrue($resource::hasPage('trash'));
    }

    public function test_the_blog_list_page_opens_newest_first(): void
    {
        StorefrontBlogPost::query()->create(['title' => 'Older article', 'slug' => 'older-article', 'content' => 'x', 'is_published' => true, 'published_at' => '2026-01-01 09:00:00']);
        StorefrontBlogPost::query()->create(['title' => 'Newer article', 'slug' => 'newer-article', 'content' => 'x', 'is_published' => true, 'published_at' => '2026-02-01 09:00:00']);

        Livewire::test(ListStorefrontBlogPosts::class)
            ->assertSuccessful()
            ->assertSeeInOrder(['Newer article', 'Older article']);
    }
}
