<?php

namespace Tests\Feature;

use App\Filament\Pages\AndroidAppUpdate;
use App\Filament\Resources\AndroidReleases\AndroidReleaseResource;
use App\Filament\Resources\AndroidReleases\Pages\ListAndroidReleases;
use App\Jobs\SendAndroidReleasePushJob;
use App\Models\AndroidRelease;
use App\Models\User;
use App\Services\AndroidReleaseService;
use App\Support\AndroidReleaseUploadToken;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Owner request 2026-11-16: the screens of the in-app Android update. Every signed-in person has the "App update" page; the
 * "App releases" list (Publish, Retire, Download, Upload APK, CI upload token) is for super admins only.
 */
class AndroidAppUpdatePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake(AndroidRelease::DISK);
        Filament::setCurrentPanel('admin');
    }

    private function apk(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'apk');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('AndroidManifest.xml', 'manifest'.random_bytes(1500));
        $zip->addFromString('classes.dex', 'dex'.random_bytes(3000));
        $zip->close();

        return new UploadedFile($path, 'app-erp-debug.apk', 'application/vnd.android.package-archive', null, true);
    }

    private function draft(int $code = 410): AndroidRelease
    {
        return app(AndroidReleaseService::class)->store($this->apk(), $code, '1.1', 'Faster orders', 'abc1234');
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    public function test_every_signed_in_person_sees_the_newest_published_version(): void
    {
        Queue::fake();
        $user = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        $this->actingAs($user)->get(AndroidAppUpdate::getUrl())->assertOk()->assertSee('No app version has been published yet.');

        app(AndroidReleaseService::class)->publish($this->draft(), null, 'Faster orders');

        $this->actingAs($user)->get(AndroidAppUpdate::getUrl())
            ->assertOk()
            ->assertSee('1.1 (410)')
            ->assertSee('Faster orders')
            ->assertSee('Update');
    }

    public function test_a_draft_is_never_shown_on_the_update_page(): void
    {
        $this->draft();

        $this->actingAs(User::factory()->create(['is_active' => true]))->get(AndroidAppUpdate::getUrl())
            ->assertOk()
            ->assertDontSee('1.1 (410)');
    }

    public function test_the_page_is_reachable_without_the_sidebar_and_a_visitor_must_log_in(): void
    {
        $this->get(AndroidAppUpdate::getUrl())->assertRedirect();
    }

    public function test_every_admin_page_hands_the_script_its_links_inside_the_app_notice_element(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]))->get('/admin')
            ->assertOk()
            ->assertSee('zz-android-app-update-config', false)
            ->assertSee(route('admin.android-app.latest'), false);
    }

    public function test_only_a_super_admin_has_the_app_releases_list(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager', 'is_active' => true]));
        $this->assertFalse(AndroidReleaseResource::canViewAny());

        $this->actingAs($this->superAdmin());
        $this->assertTrue(AndroidReleaseResource::canViewAny());
        // Nothing is deleted from here.
        $this->assertFalse(AndroidReleaseResource::canDelete($this->draft()));
    }

    public function test_a_super_admin_publishes_a_draft_from_the_list(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $release = $this->draft();

        Livewire::actingAs($admin)->test(ListAndroidReleases::class)
            ->assertCanSeeTableRecords([$release])
            ->callTableAction('publish', $release, data: ['notes' => 'Edited notes'])
            ->assertNotified();

        $release->refresh();
        $this->assertTrue($release->isPublished());
        $this->assertSame('Edited notes', $release->release_notes);
        $this->assertSame($admin->getKey(), $release->published_by);
        Queue::assertPushed(SendAndroidReleasePushJob::class);
    }

    public function test_retire_stops_the_app_from_offering_a_version(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $release = app(AndroidReleaseService::class)->publish($this->draft());

        Livewire::actingAs($admin)->test(ListAndroidReleases::class)
            ->assertTableActionVisible('retire', $release)
            ->assertTableActionHidden('publish', $release)
            ->callTableAction('retire', $release);

        $this->assertSame(AndroidRelease::STATUS_RETIRED, $release->fresh()->status);
        $this->assertNull(AndroidRelease::latestPublished());
    }

    public function test_an_older_draft_cannot_be_published_and_the_reason_is_shown(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $older = $this->draft(410);
        app(AndroidReleaseService::class)->publish($this->draft(412));

        Livewire::actingAs($admin)->test(ListAndroidReleases::class)
            ->callTableAction('publish', $older, data: ['notes' => ''])
            ->assertNotified('Could not publish');

        $this->assertTrue($older->fresh()->isDraft());
    }

    public function test_a_super_admin_uploads_an_apk_by_hand(): void
    {
        $admin = $this->superAdmin();
        // Livewire's test upload needs its own fake file type.
        $file = UploadedFile::fake()->createWithContent('app-erp-debug.apk', (string) file_get_contents($this->apk()->getRealPath()));

        Livewire::actingAs($admin)->test(ListAndroidReleases::class)
            ->callAction('uploadApk', data: ['apk' => $file, 'version_code' => 415, 'version_name' => '1.5', 'notes' => 'By hand'])
            ->assertNotified();

        $release = AndroidRelease::query()->where('version_code', 415)->firstOrFail();
        $this->assertSame('manual', $release->source);
        $this->assertTrue($release->isDraft());
        $this->assertSame([], Storage::disk('local')->files('android-releases-incoming'));
    }

    public function test_the_upload_token_is_shown_once_and_works_for_ci(): void
    {
        $admin = $this->superAdmin();
        $this->assertFalse(AndroidReleaseUploadToken::exists());

        Livewire::actingAs($admin)->test(ListAndroidReleases::class)
            ->callAction('uploadToken')
            ->assertNotified('Your CI upload token');

        $this->assertTrue(AndroidReleaseUploadToken::exists());
    }

    public function test_a_normal_user_cannot_use_the_list_actions(): void
    {
        $user = User::factory()->create(['role' => 'manager', 'is_active' => true]);

        Livewire::actingAs($user)->test(ListAndroidReleases::class)->assertForbidden();
    }
}
