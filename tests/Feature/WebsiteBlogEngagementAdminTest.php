<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontBlogComments\Pages\ListStorefrontBlogComments;
use App\Filament\Resources\StorefrontBlogComments\Pages\TrashedStorefrontBlogComments;
use App\Filament\Resources\StorefrontBlogComments\StorefrontBlogCommentResource;
use App\Filament\Resources\StorefrontBlogSubscribers\Pages\ListStorefrontBlogSubscribers;
use App\Filament\Resources\StorefrontBlogSubscribers\Pages\TrashedStorefrontBlogSubscribers;
use App\Filament\Resources\StorefrontBlogSubscribers\StorefrontBlogSubscriberResource;
use App\Models\Company;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Site → Website content → Blog comments and Blog subscribers (Noor Solar move, step 1b): moderation, the tabs, the
 * CSV, Trash, and who may do what (settings managers moderate and export, only a Super Admin deletes).
 */
class WebsiteBlogEngagementAdminTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected StorefrontBlogPost $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $this->session(['current_company_id' => $this->company->getKey()]);
        $this->post = StorefrontBlogPost::query()->create(['title' => 'DC cable sizing', 'slug' => 'dc-cable-sizing', 'content' => 'Text.', 'is_published' => true]);
    }

    public function test_staff_hide_put_back_to_waiting_and_approve_a_comment(): void
    {
        $comment = $this->comment('Karim', 'Great guide');

        Livewire::actingAs($this->admin)
            ->test(ListStorefrontBlogComments::class)
            ->assertCanSeeTableRecords([$comment])
            ->callTableAction('hide', $comment)
            ->assertHasNoTableActionErrors();
        $this->assertSame(StorefrontBlogComment::STATUS_HIDDEN, $comment->fresh()->status);

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogComments::class)->callTableAction('markPending', $comment);
        $this->assertSame(StorefrontBlogComment::STATUS_PENDING, $comment->fresh()->status);

        Livewire::actingAs($this->admin)->test(ListStorefrontBlogComments::class)->callTableAction('approve', $comment);
        $this->assertSame(StorefrontBlogComment::STATUS_APPROVED, $comment->fresh()->status);
    }

    public function test_the_tabs_split_the_comments_by_status(): void
    {
        $approved = $this->comment('A', 'Approved one');
        $pending = $this->comment('P', 'Pending one', StorefrontBlogComment::STATUS_PENDING);
        $hidden = $this->comment('H', 'Hidden one', StorefrontBlogComment::STATUS_HIDDEN);

        Livewire::actingAs($this->admin)
            ->test(ListStorefrontBlogComments::class)
            ->assertCanSeeTableRecords([$approved, $pending, $hidden])
            ->set('activeTab', StorefrontBlogComment::STATUS_HIDDEN)
            ->assertCanSeeTableRecords([$hidden])
            ->assertCanNotSeeTableRecords([$approved, $pending]);
    }

    public function test_a_super_admin_deletes_a_comment_into_trash_after_typing_the_name(): void
    {
        $comment = $this->comment('Karim', 'Spam link');

        Livewire::actingAs($this->admin)
            ->test(ListStorefrontBlogComments::class)
            ->callTableAction('delete', $comment, data: ['confirmation' => 'Karim'])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted($comment);
        $this->actingAs($this->admin);
        $this->assertTrue(TrashedStorefrontBlogComments::canAccess());
    }

    public function test_a_settings_manager_moderates_and_exports_but_sees_no_delete_and_no_trash(): void
    {
        UserRole::query()->create(['name' => 'Site editor', 'slug' => 'site_editor', 'permissions' => ['dashboard.view', 'settings.view', 'settings.manage'], 'is_active' => true]);
        $editor = $this->staff('site_editor');
        $comment = $this->comment('Karim', 'Hello');
        $subscriber = StorefrontBlogSubscriber::query()->create(['email' => 'reader@example.test', 'locale' => 'en']);

        $this->actingAs($editor);
        $this->assertTrue(StorefrontBlogCommentResource::canViewAny());
        $this->assertTrue(StorefrontBlogSubscriberResource::canViewAny());
        foreach ([StorefrontBlogCommentResource::class, StorefrontBlogSubscriberResource::class] as $resource) {
            $this->assertFalse($resource::canDeleteAny(), $resource);
            $this->assertFalse($resource::canRestoreAny(), $resource);
        }
        $this->assertFalse(TrashedStorefrontBlogComments::canAccess());
        $this->assertFalse(TrashedStorefrontBlogSubscribers::canAccess());

        Livewire::actingAs($editor)
            ->test(ListStorefrontBlogComments::class)
            ->assertTableActionHidden('delete', $comment)
            ->assertActionHidden('trash')
            ->callTableAction('hide', $comment);
        $this->assertSame(StorefrontBlogComment::STATUS_HIDDEN, $comment->fresh()->status);

        Livewire::actingAs($editor)
            ->test(ListStorefrontBlogSubscribers::class)
            ->assertTableActionHidden('delete', $subscriber)
            ->assertActionHidden('trash');

        $this->get(route('storefront-blog-subscribers.export'))->assertOk();
        $this->assertNotSoftDeleted($comment);
        $this->assertNotSoftDeleted($subscriber);
    }

    public function test_staff_without_settings_rights_cannot_open_either_list_or_download(): void
    {
        $sales = $this->staff('sales_staff');

        $this->actingAs($sales);
        $this->assertFalse(StorefrontBlogCommentResource::canViewAny());
        $this->assertFalse(StorefrontBlogSubscriberResource::canViewAny());
        $this->get(route('storefront-blog-subscribers.export'))->assertForbidden();

        auth()->logout();
        $this->get(route('storefront-blog-subscribers.export'))->assertRedirect();
    }

    public function test_the_csv_lists_this_companys_subscribers_without_trash_and_safe_for_excel(): void
    {
        StorefrontBlogSubscriber::query()->create(['email' => 'first@example.test', 'locale' => 'bn']);
        StorefrontBlogSubscriber::query()->create(['email' => '=cmd@example.test', 'locale' => 'en']);
        StorefrontBlogSubscriber::query()->create(['email' => 'gone@example.test', 'locale' => 'en'])->delete();

        $other = Company::query()->create(['name' => 'Other Co', 'slug' => 'other-co', 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($other);
        StorefrontBlogSubscriber::query()->create(['email' => 'theirs@example.test', 'locale' => 'en']);
        app(CompanyContext::class)->set($this->company);

        $response = $this->actingAs($this->admin)->get(route('storefront-blog-subscribers.export'))->assertOk();
        $lines = array_map(fn (string $line): array => str_getcsv($line, escape: '\\'), array_values(array_filter(explode("\n", $response->streamedContent()))));

        $this->assertSame(['E-mail', 'Language', 'Subscribed at'], $lines[0]);
        $emails = array_column(array_slice($lines, 1), 0);
        $this->assertSame(["'=cmd@example.test", 'first@example.test'], $emails);
    }

    protected function comment(string $author, string $content, string $status = StorefrontBlogComment::STATUS_APPROVED): StorefrontBlogComment
    {
        return StorefrontBlogComment::query()->create([
            'storefront_blog_post_id' => $this->post->getKey(),
            'author_name' => $author,
            'content' => $content,
            'status' => $status,
        ]);
    }

    protected function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
