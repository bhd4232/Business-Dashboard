<?php

namespace Tests\Feature;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\StorefrontCaseStudies\Pages\CreateStorefrontCaseStudy;
use App\Filament\Resources\StorefrontCaseStudies\Pages\EditStorefrontCaseStudy;
use App\Filament\Resources\StorefrontCaseStudies\Pages\ListStorefrontCaseStudies;
use App\Filament\Resources\StorefrontCaseStudies\Pages\TrashedStorefrontCaseStudies;
use App\Filament\Resources\StorefrontCaseStudies\StorefrontCaseStudyResource;
use App\Filament\Resources\StorefrontPortalRequests\Pages\EditStorefrontPortalRequest;
use App\Filament\Resources\StorefrontPortalRequests\Pages\ListStorefrontPortalRequests;
use App\Filament\Resources\StorefrontPortalRequests\StorefrontPortalRequestResource;
use App\Filament\Resources\StorefrontProjects\Pages\CreateStorefrontProject;
use App\Filament\Resources\StorefrontRedirects\Pages\CreateStorefrontRedirect;
use App\Filament\Resources\StorefrontRedirects\Pages\ListStorefrontRedirects;
use App\Filament\Resources\StorefrontRedirects\StorefrontRedirectResource;
use App\Filament\Resources\StorefrontTeamMembers\Pages\CreateStorefrontTeamMember;
use App\Filament\Resources\StorefrontTeamMembers\Pages\EditStorefrontTeamMember;
use App\Filament\Resources\StorefrontTeamMembers\StorefrontTeamMemberResource;
use App\Models\Category;
use App\Models\Company;
use App\Models\StorefrontCaseStudy;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontProject;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontTeamMember;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Support\Menu\AdminMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The admin screens the Tasneem Knit website's admin moved into (Tasneem move, step 2a): Verified reviews, Management
 * team, Guest-post requests and Redirects in the Website section of the menu, the gallery fields of a project and the
 * parent category. Settings managers open and change them; only a Super Admin deletes, and the Gate says the same.
 */
class TasneemWebsiteAdminScreensTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $this->session(['current_company_id' => $this->company->getKey()]);
        $this->actingAs($this->admin);
    }

    // -------------------------------------------------------------- redirects

    public function test_a_redirect_is_saved_with_its_old_address_as_a_path(): void
    {
        Livewire::test(CreateStorefrontRedirect::class)
            ->assertSet('data.is_permanent', true)
            ->fillForm(['source' => 'https://tasneemknitindustry.com/old-page/', 'destination' => '/machines', 'reason' => 'Page renamed'])
            ->call('create')
            ->assertHasNoFormErrors();

        $redirect = StorefrontRedirect::query()->sole();
        $this->assertSame('/old-page', $redirect->source);
        $this->assertSame('/machines', $redirect->destination);
        $this->assertTrue($redirect->is_permanent);
        $this->assertSame($this->company->getKey(), $redirect->company_id);
    }

    public function test_a_redirect_needs_a_usable_new_address_and_an_old_address_used_once(): void
    {
        StorefrontRedirect::query()->create(['source' => '/taken', 'destination' => '/x']);

        Livewire::test(CreateStorefrontRedirect::class)
            ->fillForm(['source' => '/taken', 'destination' => 'javascript:alert(1)'])
            ->call('create')
            ->assertHasFormErrors(['source' => 'unique', 'destination']);

        Livewire::test(CreateStorefrontRedirect::class)
            ->fillForm(['source' => '/', 'destination' => '/machines'])
            ->call('create')
            ->assertHasFormErrors(['source']);

        $this->assertSame(1, StorefrontRedirect::query()->count());
    }

    public function test_the_redirect_list_opens(): void
    {
        StorefrontRedirect::query()->create(['source' => '/old', 'destination' => '/new']);

        Livewire::test(ListStorefrontRedirects::class)->assertSuccessful()->assertSee('/old');
    }

    // ----------------------------------------------------------- case studies

    public function test_a_verified_review_is_saved_pending_with_its_bangla_text_photos_and_video(): void
    {
        Livewire::test(CreateStorefrontCaseStudy::class)
            ->assertSet('data.status', StorefrontCaseStudy::STATUS_PENDING)
            ->fillForm([
                'name' => 'Rahim Uddin',
                'customer_company' => 'Rahim Textiles',
                'district' => 'Gazipur',
                'machine_model' => 'Jiunn Long 34"',
                'rating' => 5,
                'headline' => 'Production up by a third',
                'story' => 'We bought two machines.',
                'video_type' => StorefrontCaseStudy::VIDEO_YOUTUBE,
                'video_url' => 'https://www.youtube.com/watch?v=abc',
                'translations' => ['name' => ['bn' => 'রহিম উদ্দিন']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $study = StorefrontCaseStudy::query()->sole();
        $this->assertSame('rahim-uddin', $study->slug, 'the address is made from the name');
        $this->assertSame(StorefrontCaseStudy::STATUS_PENDING, $study->status);
        $this->assertSame('রহিম উদ্দিন', $study->translationFor('name', 'bn'));
        $this->assertSame('https://www.youtube.com/watch?v=abc', $study->video_url);
    }

    public function test_a_youtube_video_needs_its_link(): void
    {
        Livewire::test(CreateStorefrontCaseStudy::class)
            ->fillForm(['name' => 'Rahim', 'slug' => 'rahim', 'video_type' => StorefrontCaseStudy::VIDEO_YOUTUBE, 'video_url' => ''])
            ->call('create')
            ->assertHasFormErrors(['video_url' => 'required']);
    }

    public function test_staff_approve_and_reject_a_verified_review_from_the_list(): void
    {
        $study = StorefrontCaseStudy::query()->create(['name' => 'Rahim', 'slug' => 'rahim']);

        Livewire::test(ListStorefrontCaseStudies::class)
            ->assertCanSeeTableRecords([$study])
            ->callTableAction('approve', $study);
        $this->assertSame(StorefrontCaseStudy::STATUS_APPROVED, $study->fresh()->status);

        Livewire::test(ListStorefrontCaseStudies::class)->callTableAction('reject', $study);
        $this->assertSame(StorefrontCaseStudy::STATUS_REJECTED, $study->fresh()->status);
    }

    public function test_a_verified_review_goes_to_trash_after_its_name_is_typed(): void
    {
        $study = StorefrontCaseStudy::query()->create(['name' => 'Rahim', 'slug' => 'rahim']);

        Livewire::test(EditStorefrontCaseStudy::class, ['record' => $study->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'wrong'])
            ->assertHasActionErrors(['confirmation']);
        $this->assertNotSoftDeleted($study);

        Livewire::test(EditStorefrontCaseStudy::class, ['record' => $study->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Rahim'])
            ->assertHasNoActionErrors();
        $this->assertSoftDeleted($study);
        $this->assertTrue(TrashedStorefrontCaseStudies::canAccess());
    }

    // ------------------------------------------------------------------- team

    public function test_a_team_member_without_a_confirmed_name_is_saved_and_deleted_by_role(): void
    {
        Livewire::test(CreateStorefrontTeamMember::class)
            ->fillForm(['role' => 'Finance Director', 'profile_url' => '/management/finance', 'translations' => ['role' => ['bn' => 'ফাইন্যান্স ডিরেক্টর']]])
            ->call('create')
            ->assertHasNoFormErrors();

        $member = StorefrontTeamMember::query()->sole();
        $this->assertNull($member->name);
        $this->assertSame('ফাইন্যান্স ডিরেক্টর', $member->translationFor('role', 'bn'));
        $this->assertSame('Finance Director', StorefrontTeamMemberResource::getRecordTitle($member));

        Livewire::test(EditStorefrontTeamMember::class, ['record' => $member->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Finance Director'])
            ->assertHasNoActionErrors();
        $this->assertSoftDeleted($member);
    }

    public function test_a_team_member_needs_a_role_and_a_safe_profile_link(): void
    {
        Livewire::test(CreateStorefrontTeamMember::class)
            ->fillForm(['name' => 'Someone', 'role' => '', 'profile_url' => 'javascript:alert(1)'])
            ->call('create')
            ->assertHasFormErrors(['role' => 'required', 'profile_url']);
    }

    // ------------------------------------------------------- guest-post requests

    public function test_staff_change_only_the_status_and_notes_of_a_guest_post_request(): void
    {
        $request = $this->portalRequest();

        Livewire::test(ListStorefrontPortalRequests::class)->assertCanSeeTableRecords([$request]);

        Livewire::test(EditStorefrontPortalRequest::class, ['record' => $request->getRouteKey()])
            ->fillForm(['status' => StorefrontPortalRequest::STATUS_ACCEPTED, 'admin_notes' => 'Send the article by Friday.', 'name' => 'Changed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $request->refresh();
        $this->assertSame(StorefrontPortalRequest::STATUS_ACCEPTED, $request->status);
        $this->assertSame('Send the article by Friday.', $request->admin_notes);
        $this->assertSame('Ali', $request->name, 'what the visitor sent stays as sent');
        $this->assertFalse(StorefrontPortalRequestResource::canCreate());
    }

    // ------------------------------------------------------- projects, categories

    public function test_a_video_project_needs_a_file_or_a_link_and_keeps_its_machine_category(): void
    {
        $category = Category::query()->create(['name' => 'Single jersey', 'slug' => 'single-jersey', 'is_active' => true]);

        Livewire::test(CreateStorefrontProject::class)
            ->fillForm(['title' => 'Gazipur installation', 'slug' => 'gazipur-installation', 'media_type' => StorefrontProject::MEDIA_VIDEO, 'video_url' => ''])
            ->call('create')
            ->assertHasFormErrors(['video_url' => 'required']);

        Livewire::test(CreateStorefrontProject::class)
            ->fillForm([
                'title' => 'Gazipur installation',
                'slug' => 'gazipur-installation',
                'media_type' => StorefrontProject::MEDIA_VIDEO,
                'video_url' => 'https://www.youtube.com/watch?v=xyz',
                'category_id' => $category->getKey(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = StorefrontProject::query()->sole();
        $this->assertTrue($project->isVideo());
        $this->assertSame($category->getKey(), $project->category_id);
    }

    public function test_categories_go_at_most_three_levels_deep(): void
    {
        $main = Category::query()->create(['name' => 'Gadgets', 'slug' => 'gadgets', 'is_active' => true]);
        $sub = Category::query()->create(['name' => 'Fan', 'slug' => 'fan', 'is_active' => true, 'parent_id' => $main->getKey()]);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Audio', 'slug' => 'audio', 'is_active' => true, 'parent_id' => $main->getKey(), 'key_fact' => '18G – 28G', 'tags' => 'T-shirts, Leggings'])
            ->call('create')
            ->assertHasNoFormErrors();

        $audio = Category::query()->where('slug', 'audio')->sole();
        $this->assertSame($main->getKey(), $audio->parent_id);
        $this->assertSame(['T-shirts', 'Leggings'], $audio->tagList());

        // The third level (Gadgets → Fan → Solar) is allowed.
        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Solar', 'slug' => 'solar', 'is_active' => true, 'parent_id' => $sub->getKey()])
            ->call('create')
            ->assertHasNoFormErrors();
        $solar = Category::query()->where('slug', 'solar')->sole();
        $this->assertSame($sub->getKey(), $solar->parent_id);

        // A fourth level is not.
        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Too deep', 'slug' => 'too-deep', 'is_active' => true, 'parent_id' => $solar->getKey()])
            ->call('create')
            ->assertHasFormErrors(['parent_id']);

        // A category with two levels under it cannot go under another one (that would make four).
        $other = Category::query()->create(['name' => 'Appearance', 'slug' => 'appearance', 'is_active' => true]);
        Livewire::test(EditCategory::class, ['record' => $main->getRouteKey()])
            ->fillForm(['parent_id' => $other->getKey()])
            ->call('save')
            ->assertHasFormErrors(['parent_id']);

        // One with a single level under it can (Appearance → Fan → Solar), but never under its own sub-category.
        Livewire::test(EditCategory::class, ['record' => $sub->getRouteKey()])
            ->fillForm(['parent_id' => $solar->getKey()])
            ->call('save')
            ->assertHasFormErrors(['parent_id']);
        Livewire::test(EditCategory::class, ['record' => $sub->getRouteKey()])
            ->fillForm(['parent_id' => $other->getKey()])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($other->getKey(), $sub->fresh()->parent_id);

        $this->assertSame('Appearance › Fan', Category::parentOptions()[$sub->getKey()]);
        $this->assertArrayNotHasKey($solar->getKey(), Category::parentOptions(), 'A third-level category takes no sub-category.');
    }

    /** A category may store one of the Next.js website's own icons by name (ZamZam Gadget site, 2026-12-18). */
    public function test_a_category_keeps_a_website_icon_name_and_drops_anything_else(): void
    {
        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Fan', 'slug' => 'fan', 'is_active' => true, 'icon' => 'sf-wind'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame('sf-wind', Category::query()->where('slug', 'fan')->value('icon'));

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Gifts', 'slug' => 'gifts', 'is_active' => true, 'icon' => 'heroicon-o-gift'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame('heroicon-o-gift', Category::query()->where('slug', 'gifts')->value('icon'));

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Junk', 'slug' => 'junk', 'is_active' => true, 'icon' => '<script>'])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertNull(Category::query()->where('slug', 'junk')->value('icon'));

        // The Blade storefront cannot draw a website icon: it shows its default tag icon, never an error.
        $html = view('storefront.partials.category-icon', ['icon' => 'sf-wind'])->render();
        $this->assertStringContainsString('<svg', $html);
    }

    // ------------------------------------------------------------ permissions

    /** @return array<string, array{0: class-string, 1: class-string}> */
    public static function screens(): array
    {
        return [
            'verified reviews' => [StorefrontCaseStudyResource::class, StorefrontCaseStudy::class],
            'management team' => [StorefrontTeamMemberResource::class, StorefrontTeamMember::class],
            'redirects' => [StorefrontRedirectResource::class, StorefrontRedirect::class],
            'guest-post requests' => [StorefrontPortalRequestResource::class, StorefrontPortalRequest::class],
        ];
    }

    #[DataProvider('screens')]
    public function test_a_settings_manager_works_the_screen_but_only_a_super_admin_deletes(string $resource, string $model): void
    {
        $this->actingAs($this->staff('sales_staff'));
        $this->assertFalse($resource::canViewAny(), 'staff without the settings permission see nothing');
        $this->assertFalse(Gate::allows('viewAny', $model));

        UserRole::query()->create(['name' => 'Site editor', 'slug' => 'site_editor', 'permissions' => ['dashboard.view', 'settings.view', 'settings.manage'], 'is_active' => true]);
        $this->actingAs($this->staff('site_editor'));
        $this->assertTrue($resource::canViewAny());
        $this->assertTrue(Gate::allows('viewAny', $model));
        $this->assertFalse($resource::canDeleteAny());
        $this->assertFalse($resource::canRestoreAny());
        $this->assertFalse($resource::canForceDeleteAny());
        $this->assertFalse(Gate::allows('deleteAny', $model));
        $this->assertFalse(Gate::allows('restoreAny', $model));

        $this->actingAs($this->admin);
        $this->assertTrue($resource::canDeleteAny());
        $this->assertTrue(Gate::allows('deleteAny', $model));
        $this->assertTrue($resource::hasPage('trash'));
    }

    #[DataProvider('screens')]
    public function test_the_screens_are_in_the_website_section_of_the_menu(string $resource, string $model): void
    {
        $this->assertSame(Storefront::class, $resource::getCluster());
        $this->assertSame('website', AdminMenu::locate($resource)[0]->key);
    }

    public function test_a_settings_manager_sees_no_delete_on_the_redirect_list(): void
    {
        UserRole::query()->create(['name' => 'Site editor', 'slug' => 'site_editor', 'permissions' => ['dashboard.view', 'settings.view', 'settings.manage'], 'is_active' => true]);
        $editor = $this->staff('site_editor');
        StorefrontRedirect::query()->create(['source' => '/old', 'destination' => '/new']);

        Livewire::actingAs($editor)
            ->test(ListStorefrontRedirects::class)
            ->assertSuccessful()
            ->assertActionHidden('trash');
    }

    // ----------------------------------------------------------------- helpers

    protected function portalRequest(): StorefrontPortalRequest
    {
        return StorefrontPortalRequest::query()->create([
            'service' => StorefrontPortalRequest::SERVICE_GUEST_POST,
            'name' => 'Ali',
            'email' => 'ali@partner.test',
            'phone' => '01712345678',
            'site_url' => 'https://partner.example.com',
            'message' => 'We would like to write about knitting machines.',
        ]);
    }

    protected function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
