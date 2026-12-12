<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\StaffSheet;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontProject;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Website-admin move, step 3 part 2: website content, the Next.js site's settings and staff sheets on the app. */
class MobileAppOfficeWebsiteContentTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/app/office/websites/';

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->company = $this->company('Noor');
        UserRole::query()->create(['name' => 'Site Admin', 'slug' => 'site_admin', 'permissions' => ['dashboard.view', 'settings.manage'], 'is_active' => true]);
    }

    public function test_a_settings_manager_sees_every_kind_and_a_blog_writer_only_the_blog(): void
    {
        $manager = $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin')));
        $types = collect($this->getJson(self::BASE.'content', $manager)->assertOk()->json('types'))->pluck('type');
        $this->assertContains('projects', $types);
        $this->assertContains('portal_requests', $types);
        $this->assertContains('blog_posts', $types);

        $writer = $this->bearer($this->tokenFor($this->staffOf($this->company, 'blog_writer')));
        $this->assertSame(['blog_posts'], collect($this->getJson(self::BASE.'content', $writer)->assertOk()->json('types'))->pluck('type')->all());
        $this->getJson(self::BASE.'content/faqs', $writer)->assertStatus(403);
        $this->postJson(self::BASE.'content/faqs/'.$this->company->id, ['question' => 'Q', 'answer' => 'A'], $writer)->assertStatus(403);

        $sales = $this->bearer($this->tokenFor($this->staffOf($this->company, 'website_sales')));
        $this->getJson(self::BASE.'content/projects', $sales)->assertStatus(403);
        $this->getJson(self::BASE.'content/nothing', $manager)->assertStatus(404);
    }

    public function test_a_project_is_added_with_its_bangla_text_and_changed(): void
    {
        $manager = $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin')));

        $created = $this->postJson(self::BASE.'content/projects/'.$this->company->id, [
            'title' => 'Rooftop 50 kW',
            'title_bn' => 'ছাদে ৫০ কিলোওয়াট',
            'location' => 'Gazipur',
            'sort_order' => 3,
            'is_active' => true,
        ], $manager)
            ->assertCreated()
            ->assertJsonPath('item.title', 'Rooftop 50 kW')
            ->assertJsonPath('item.title_bn', 'ছাদে ৫০ কিলোওয়াট')
            ->assertJsonPath('item.slug', 'rooftop-50-kw')
            ->json('item');

        $this->patchJson(self::BASE.'content/projects/'.$this->company->id.'/'.$created['id'], ['location' => 'Dhaka', 'title_bn' => null], $manager)
            ->assertOk()
            ->assertJsonPath('item.location', 'Dhaka')
            ->assertJsonPath('item.title_bn', null)
            ->assertJsonPath('item.title', 'Rooftop 50 kW');

        $this->getJson(self::BASE.'content/projects', $manager)
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.company_id', $this->company->id);

        // A field that is not on the list (here the company) cannot be moved by the app.
        $other = $this->company('Other');
        $this->patchJson(self::BASE.'content/projects/'.$this->company->id.'/'.$created['id'], ['company_id' => $other->id, 'title' => ''], $manager)
            ->assertStatus(422);
        $this->assertSame($this->company->id, (int) $this->inCompany(fn () => StorefrontProject::query()->find($created['id']))->company_id);
    }

    public function test_a_slug_already_used_in_trash_is_refused(): void
    {
        $manager = $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin')));
        $this->inCompany(function (): void {
            StorefrontProject::query()->create(['company_id' => $this->company->id, 'title' => 'Old', 'slug' => 'factory-roof'])->delete();
        });

        $this->postJson(self::BASE.'content/projects/'.$this->company->id, ['title' => 'Factory roof'], $manager)
            ->assertStatus(422)
            ->assertJsonValidationErrors('slug');

        $this->postJson(self::BASE.'content/projects/'.$this->company->id, ['title' => 'New', 'slug' => 'bad slug!'], $manager)
            ->assertStatus(422)
            ->assertJsonValidationErrors('slug');
    }

    public function test_only_a_super_admin_deletes_and_only_after_typing_the_name(): void
    {
        $faq = $this->inCompany(fn () => StorefrontFaq::query()->create(['company_id' => $this->company->id, 'question' => 'Is there a warranty?', 'answer' => 'Yes']));
        $url = self::BASE.'content/faqs/'.$this->company->id.'/'.$faq->id;

        $this->deleteJson($url, ['confirm' => 'Is there a warranty?'], $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin'))))
            ->assertStatus(403);

        $boss = $this->bearer($this->tokenFor($this->staffOf($this->company, 'super_admin')));
        $this->getJson($url, $boss)->assertOk()->assertJsonPath('can_delete', true);
        $this->deleteJson($url, ['confirm' => 'Is there'], $boss)->assertStatus(422);
        $this->assertNotNull($this->inCompany(fn () => StorefrontFaq::query()->find($faq->id)));

        $this->deleteJson($url, ['confirm' => 'Is there a warranty?'], $boss)->assertOk();
        $this->assertNull($this->inCompany(fn () => StorefrontFaq::query()->find($faq->id)));
        $this->assertNotNull($this->inCompany(fn () => StorefrontFaq::withTrashed()->find($faq->id)), 'A deleted item goes to Trash.');
    }

    public function test_another_companys_item_is_not_found(): void
    {
        $other = $this->company('Other');
        $faq = app(CompanyContext::class)->within($other, fn () => StorefrontFaq::query()->create(['company_id' => $other->id, 'question' => 'Q', 'answer' => 'A']));
        $manager = $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin')));

        $this->getJson(self::BASE.'content/faqs/'.$other->id.'/'.$faq->id, $manager)->assertStatus(404);
        $this->patchJson(self::BASE.'content/faqs/'.$this->company->id.'/'.$faq->id, ['answer' => 'B'], $manager)->assertStatus(404);
        $this->assertSame('A', app(CompanyContext::class)->within($other, fn () => StorefrontFaq::query()->find($faq->id))->answer);
    }

    public function test_a_blog_writer_writes_a_post_and_sets_its_cover(): void
    {
        Storage::fake('public');
        $writer = $this->bearer($this->tokenFor($this->staffOf($this->company, 'blog_writer')));

        $post = $this->postJson(self::BASE.'content/blog_posts/'.$this->company->id, [
            'title' => 'Solar in the rainy season',
            'content' => '<p>Text</p>',
            'is_published' => true,
        ], $writer)
            ->assertCreated()
            ->assertJsonPath('item.is_published', true)
            ->json('item');
        $this->assertNotNull($post['published_at']);

        $this->post(self::BASE.'content/blog_posts/'.$this->company->id.'/'.$post['id'].'/picture', [
            'field' => 'cover_image',
            'picture' => UploadedFile::fake()->image('cover.jpg', 800, 600),
        ], $writer + ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $saved = $this->inCompany(fn () => StorefrontBlogPost::query()->find($post['id']));
        $this->assertNotEmpty($saved->cover_image);
        $this->assertStringContainsString('storefront/blog', $saved->cover_image);

        $this->post(self::BASE.'content/blog_posts/'.$this->company->id.'/'.$post['id'].'/picture', ['field' => 'title', 'picture' => UploadedFile::fake()->image('x.jpg')], $writer + ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->postJson(self::BASE.'content/blog_posts/'.$this->company->id.'/'.$post['id'].'/picture', ['field' => 'cover_image', 'remove' => true], $writer)
            ->assertOk();
        $this->assertNull($this->inCompany(fn () => StorefrontBlogPost::query()->find($post['id']))->cover_image);

        // A picture inside the article: stored, and its address sent back for the Markdown text.
        $url = $this->post(self::BASE.'content/blog_posts/'.$this->company->id.'/'.$post['id'].'/inline-picture', [
            'picture' => UploadedFile::fake()->image('inside.jpg', 600, 400),
        ], $writer + ['Accept' => 'application/json'])
            ->assertOk()
            ->json('url');
        $this->assertStringContainsString('storefront/blog/inline', (string) $url);
        $this->post(self::BASE.'content/faqs/'.$this->company->id.'/'.$post['id'].'/inline-picture', ['picture' => UploadedFile::fake()->image('x.jpg')], $writer + ['Accept' => 'application/json'])
            ->assertNotFound();
    }

    public function test_a_redirect_follows_the_webs_address_rules(): void
    {
        $manager = $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin')));
        $url = self::BASE.'content/redirects/'.$this->company->id;

        $this->postJson($url, ['source' => '/', 'destination' => '/machines'], $manager)->assertStatus(422)->assertJsonValidationErrors('source');
        $this->postJson($url, ['source' => '/old', 'destination' => 'machines'], $manager)->assertStatus(422)->assertJsonValidationErrors('destination');
        $this->postJson($url, ['source' => '/old', 'destination' => '/new'], $manager)->assertCreated();
        $this->postJson($url, ['source' => '/old/', 'destination' => '/other'], $manager)->assertStatus(422)->assertJsonValidationErrors('source');
        $this->assertSame(1, $this->inCompany(fn () => StorefrontRedirect::query()->count()));
    }

    public function test_guest_post_requests_take_only_a_status_and_a_note_and_cannot_be_added(): void
    {
        $request = $this->inCompany(fn () => StorefrontPortalRequest::query()->create([
            'company_id' => $this->company->id, 'service' => StorefrontPortalRequest::SERVICE_GUEST_POST, 'name' => 'Blogger', 'email' => 'b@example.com', 'phone' => '01700000009', 'site_url' => 'https://blog.example.com', 'message' => 'Guest post offer', 'status' => StorefrontPortalRequest::STATUS_NEW,
        ]));
        $manager = $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin')));
        $url = self::BASE.'content/portal_requests/'.$this->company->id;

        $this->getJson($url.'/'.$request->id, $manager)->assertOk()->assertJsonPath('item.email', 'b@example.com');
        $this->patchJson($url.'/'.$request->id, ['status' => StorefrontPortalRequest::STATUS_ACCEPTED, 'admin_notes' => 'Send the draft', 'email' => 'x@example.com'], $manager)
            ->assertOk()
            ->assertJsonPath('item.status', StorefrontPortalRequest::STATUS_ACCEPTED)
            ->assertJsonPath('item.email', 'b@example.com');
        $this->patchJson($url.'/'.$request->id, ['status' => 'maybe'], $manager)->assertStatus(422);
        $this->postJson($url, ['status' => 'new'], $manager)->assertStatus(403);
    }

    public function test_the_nextjs_settings_are_read_and_changed_by_a_settings_manager(): void
    {
        $this->inCompany(fn () => StorefrontSetting::query()->create(['company_id' => $this->company->id, 'site_type' => StorefrontSetting::SITE_NEXTJS]));
        $manager = $this->bearer($this->tokenFor($this->staffOf($this->company, 'site_admin')));
        $url = self::BASE.'settings/'.$this->company->id;

        $this->patchJson($url, ['tagline' => 'Power for every roof', 'tagline_bn' => 'প্রতিটি ছাদে বিদ্যুৎ', 'portal_is_open' => true, 'portal_contact_email' => 'portal@example.com'], $manager)
            ->assertOk()
            ->assertJsonPath('settings.tagline', 'Power for every roof')
            ->assertJsonPath('settings.tagline_bn', 'প্রতিটি ছাদে বিদ্যুৎ')
            ->assertJsonPath('settings.portal_is_open', true);

        $this->getJson($url, $manager)->assertOk()->assertJsonPath('settings.portal_contact_email', 'portal@example.com');
        $this->patchJson($url, ['portal_contact_email' => 'not an email'], $manager)->assertStatus(422);
        $this->patchJson($url, ['tagline' => 'X'], $this->bearer($this->tokenFor($this->staffOf($this->company, 'website_sales'))))->assertStatus(403);
    }

    public function test_staff_sheets_are_made_saved_and_a_stale_save_is_refused(): void
    {
        $owner = $this->staffOf($this->company, 'website_sales');
        $colleague = $this->staffOf($this->company, 'website_sales');
        $mine = $this->bearer($this->tokenFor($owner));
        $theirs = $this->bearer($this->tokenFor($colleague));

        $sheet = $this->postJson(self::BASE.'sheets/'.$this->company->id, ['title' => 'Battery prices', 'template' => 'price-list'], $mine)
            ->assertCreated()
            ->assertJsonPath('sheet.title', 'Battery prices')
            ->assertJsonPath('sheet.visibility', StaffSheet::VISIBILITY_TEAM)
            ->json('sheet');
        $url = self::BASE.'sheets/'.$this->company->id.'/'.$sheet['id'];

        $this->getJson(self::BASE.'sheets', $theirs)->assertOk()->assertJsonCount(1, 'items');

        $saved = $this->patchJson($url, ['data' => ['data' => [['A', 'B']]], 'base_updated_at' => $sheet['updated_at']], $theirs)
            ->assertOk()
            ->assertJsonPath('sheet.rows', 1)
            ->json('sheet');
        $this->assertNotSame($sheet['updated_at'], $saved['updated_at']);

        // The owner still has the old version open: their save is refused instead of overwriting.
        $this->patchJson($url, ['title' => 'Mine', 'base_updated_at' => $sheet['updated_at']], $mine)
            ->assertStatus(409)
            ->assertJsonPath('error', 'sheet_conflict');

        // Only the owner deletes (after typing the name), and only the owner may make it private.
        $this->patchJson($url, ['visibility' => StaffSheet::VISIBILITY_PRIVATE], $theirs)->assertStatus(422);
        $this->deleteJson($url, ['confirm' => 'Battery prices'], $theirs)->assertStatus(403);
        $this->deleteJson($url, ['confirm' => 'Battery'], $mine)->assertStatus(422);
        $this->deleteJson($url, ['confirm' => 'Battery prices'], $mine)->assertOk();
        $this->assertSame(0, $this->inCompany(fn () => StaffSheet::query()->count()));
    }

    public function test_a_private_sheet_is_hidden_from_colleagues_and_sheets_need_their_permission(): void
    {
        $owner = $this->staffOf($this->company, 'website_sales');
        $sheet = $this->postJson(self::BASE.'sheets/'.$this->company->id, ['title' => 'My notes', 'visibility' => StaffSheet::VISIBILITY_PRIVATE], $this->bearer($this->tokenFor($owner)))
            ->assertCreated()
            ->json('sheet');

        $colleague = $this->bearer($this->tokenFor($this->staffOf($this->company, 'website_sales')));
        $this->getJson(self::BASE.'sheets', $colleague)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::BASE.'sheets/'.$this->company->id.'/'.$sheet['id'], $colleague)->assertStatus(404);

        $this->getJson(self::BASE.'sheets', $this->bearer($this->tokenFor($this->staffOf($this->company, 'blog_writer'))))->assertStatus(403);
    }

    private function inCompany(callable $read): mixed
    {
        return app(CompanyContext::class)->within($this->company, $read);
    }

    private function company(string $name): Company
    {
        return Company::query()->create(['name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'currency' => 'BDT', 'is_active' => true]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
