<?php

namespace Tests\Feature;

use App\Jobs\SendAndroidReleasePushJob;
use App\Models\AndroidRelease;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\AndroidReleasePushService;
use App\Services\AndroidReleaseService;
use App\Services\FirebaseHttpV1Sender;
use App\Support\AndroidReleaseUploadToken;
use App\Support\FirebasePushResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Tests\TestCase;
use ZipArchive;

/**
 * Owner request 2026-11-16: the Android app updates itself from the ERP. CI hands every build over as a draft, a super
 * admin publishes one, the app asks which build is the latest and downloads it through a signed link.
 */
class AndroidReleaseUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AndroidRelease::DISK);
    }

    /** A file that looks like an APK to the checks: a zip with AndroidManifest.xml and classes.dex. */
    private function apk(string $name = 'app.apk', string $marker = 'one'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'apk');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        // Random bytes do not compress away, so the file is a believable size.
        $zip->addFromString('AndroidManifest.xml', 'manifest-'.$marker.random_bytes(1500));
        $zip->addFromString('classes.dex', 'dex-'.$marker.random_bytes(3000));
        $zip->close();

        return new UploadedFile($path, $name, 'application/vnd.android.package-archive', null, true);
    }

    private function draft(int $code = 410, string $name = '1.0'): AndroidRelease
    {
        return app(AndroidReleaseService::class)->store($this->apk(), $code, $name, 'notes', 'abc123');
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    public function test_the_upload_needs_the_token_a_super_admin_generated(): void
    {
        $file = ['apk' => $this->apk(), 'version_code' => 410];

        $this->post('/api/android-releases', $file, ['Accept' => 'application/json'])->assertUnauthorized();

        $token = AndroidReleaseUploadToken::generate();

        $this->withToken('zzapk_wrong')->post('/api/android-releases', $file, ['Accept' => 'application/json'])->assertUnauthorized();
        $this->assertSame(0, AndroidRelease::query()->count());

        $this->withToken($token)->post('/api/android-releases', ['apk' => $this->apk(), 'version_code' => 410, 'version_name' => '1.0', 'notes' => 'First', 'git_commit' => 'abc123'], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('version_code', 410);

        $release = AndroidRelease::query()->sole();
        Storage::disk(AndroidRelease::DISK)->assertExists($release->apk_path);
        $this->assertSame(hash_file('sha256', Storage::disk(AndroidRelease::DISK)->path($release->apk_path)), $release->apk_sha256);
        $this->assertSame('ci', $release->source);
    }

    public function test_only_the_hash_of_the_token_is_stored_and_a_new_token_replaces_the_old_one(): void
    {
        $first = AndroidReleaseUploadToken::generate();

        $this->assertTrue(AndroidReleaseUploadToken::matches($first));
        $this->assertStringNotContainsString($first, (string) \App\Models\AppSetting::query()->where('key', AndroidReleaseUploadToken::SETTING_KEY)->value('value'));

        $second = AndroidReleaseUploadToken::generate();

        $this->assertFalse(AndroidReleaseUploadToken::matches($first));
        $this->assertTrue(AndroidReleaseUploadToken::matches($second));

        AndroidReleaseUploadToken::revoke();

        $this->assertFalse(AndroidReleaseUploadToken::matches($second));
        $this->assertFalse(AndroidReleaseUploadToken::exists());
    }

    public function test_a_file_that_is_not_an_apk_is_refused(): void
    {
        $token = AndroidReleaseUploadToken::generate();
        $text = UploadedFile::fake()->createWithContent('app.apk', str_repeat('not an apk ', 300));

        $this->withToken($token)->post('/api/android-releases', ['apk' => $text, 'version_code' => 411], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('apk');

        $this->assertSame(0, AndroidRelease::query()->count());
    }

    public function test_the_same_version_replaces_its_draft_but_never_a_published_one(): void
    {
        $service = app(AndroidReleaseService::class);
        $first = $service->store($this->apk('a.apk', 'one'), 410, '1.0');
        $again = $service->store($this->apk('b.apk', 'two'), 410, '1.0b');

        $this->assertSame($first->getKey(), $again->getKey());
        $this->assertSame('1.0b', $again->version_name);
        $this->assertNotSame($first->apk_sha256, $again->apk_sha256);
        $this->assertSame(1, AndroidRelease::query()->count());

        Queue::fake();
        $service->publish($again);

        $this->expectException(ValidationException::class);
        $service->store($this->apk('c.apk', 'three'), 410, '1.0c');
    }

    public function test_only_the_newest_drafts_are_kept(): void
    {
        $service = app(AndroidReleaseService::class);

        foreach (range(401, 408) as $code) {
            $service->store($this->apk("{$code}.apk", (string) $code), $code, "v{$code}");
        }

        $kept = AndroidRelease::query()->orderBy('version_code')->pluck('version_code')->all();

        $this->assertSame([404, 405, 406, 407, 408], $kept);
        Storage::disk(AndroidRelease::DISK)->assertMissing('android-releases/zamzam-erp-401.apk');
        Storage::disk(AndroidRelease::DISK)->assertExists('android-releases/zamzam-erp-408.apk');
    }

    public function test_publishing_marks_the_build_and_queues_one_push(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $release = $this->draft();

        $published = app(AndroidReleaseService::class)->publish($release, $admin, 'What is new');

        $this->assertTrue($published->isPublished());
        $this->assertSame($admin->getKey(), $published->published_by);
        $this->assertSame('What is new', $published->release_notes);
        $this->assertNotNull($published->published_at);
        Queue::assertPushed(SendAndroidReleasePushJob::class, fn ($job) => $job->releaseId === $published->getKey());

        // Publishing again does nothing more.
        app(AndroidReleaseService::class)->publish($published->fresh(), $admin);
        Queue::assertPushed(SendAndroidReleasePushJob::class, 1);
    }

    public function test_an_older_build_cannot_be_published_after_a_newer_one(): void
    {
        Queue::fake();
        $service = app(AndroidReleaseService::class);
        $older = $this->draft(410);
        $newer = $this->draft(412);

        $service->publish($newer);

        try {
            $service->publish($older);
            $this->fail('Publishing an older build should be refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('release', $exception->errors());
        }

        $this->assertTrue($older->fresh()->isDraft());
    }

    public function test_a_build_whose_file_is_gone_cannot_be_published(): void
    {
        Queue::fake();
        $release = $this->draft();
        Storage::disk(AndroidRelease::DISK)->delete($release->apk_path);

        $this->expectException(ValidationException::class);
        app(AndroidReleaseService::class)->publish($release);
    }

    public function test_the_app_is_told_when_a_newer_build_is_published(): void
    {
        Queue::fake();
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->getJson(route('admin.android-app.latest', ['installed' => 400]))
            ->assertOk()
            ->assertJsonPath('update_available', false)
            ->assertJsonPath('latest', null);

        $release = $this->draft(410, '1.1');
        // A draft is never offered.
        $this->actingAs($user)->getJson(route('admin.android-app.latest', ['installed' => 400]))->assertJsonPath('latest', null);

        app(AndroidReleaseService::class)->publish($release, null, 'Faster orders');

        $this->actingAs($user)->getJson(route('admin.android-app.latest', ['installed' => 400]))
            ->assertOk()
            ->assertJsonPath('update_available', true)
            ->assertJsonPath('latest.version_code', 410)
            ->assertJsonPath('latest.version_name', '1.1')
            ->assertJsonPath('latest.notes', 'Faster orders')
            ->assertJsonPath('latest.sha256', $release->apk_sha256)
            ->assertJsonPath('latest.size', $release->apk_size);

        // Already on this build, or newer: nothing to install. A browser (no installed code) just gets the info.
        $this->actingAs($user)->getJson(route('admin.android-app.latest', ['installed' => 410]))->assertJsonPath('update_available', false);
        $this->actingAs($user)->getJson(route('admin.android-app.latest', ['installed' => 999]))->assertJsonPath('update_available', false);
        $this->actingAs($user)->getJson(route('admin.android-app.latest'))->assertJsonPath('update_available', false)->assertJsonPath('latest.version_code', 410);
    }

    public function test_the_update_info_needs_a_login(): void
    {
        $this->getJson(route('admin.android-app.latest'))->assertUnauthorized();
    }

    public function test_the_apk_is_downloaded_through_a_signed_link_only(): void
    {
        Queue::fake();
        $release = $this->draft();
        app(AndroidReleaseService::class)->publish($release);
        $user = User::factory()->create(['is_active' => true]);

        $url = $this->actingAs($user)->getJson(route('admin.android-app.latest', ['installed' => 1]))->json('latest.download_url');

        $this->assertStringContainsString('signature=', $url);

        $response = $this->get($url);
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive')
            ->assertHeader('X-Content-SHA256', $release->apk_sha256);
        $this->assertSame($release->apk_size, (int) $response->headers->get('Content-Length'));

        // Without the signature, or with a changed one, it is refused.
        $this->get(route('android-app.download', ['release' => $release->getKey()]))->assertForbidden();
        $this->get($url.'x')->assertForbidden();

        // An expired link is refused too.
        $expired = URL::temporarySignedRoute('android-app.download', now()->subMinute(), ['release' => $release->getKey()]);
        $this->get($expired)->assertForbidden();
    }

    public function test_a_signed_link_to_a_missing_file_is_a_404(): void
    {
        $release = $this->draft();
        Storage::disk(AndroidRelease::DISK)->delete($release->apk_path);

        $this->get($release->signedDownloadUrl())->assertNotFound();
    }

    public function test_the_push_goes_only_to_android_erp_phones_that_are_behind(): void
    {
        Queue::fake();
        $release = $this->draft(410, '1.1');
        app(AndroidReleaseService::class)->publish($release);

        $active = User::factory()->create(['is_active' => true]);
        $inactive = User::factory()->create(['is_active' => false]);

        $device = fn (User $user, string $token, array $attributes = []) => PushDevice::query()->create([
            'user_id' => $user->getKey(), 'token' => $token, 'token_hash' => hash('sha256', $token), 'platform' => 'android',
            'app' => PushDevice::APP_ERP, 'is_active' => true, ...$attributes,
        ]);

        $device($active, 'behind', ['app_version_code' => 400]);
        $device($active, 'unknown-version');
        $device($active, 'up-to-date', ['app_version_code' => 410]);
        $device($active, 'mail-app', ['app' => PushDevice::APP_MAIL, 'app_version_code' => 1]);
        $device($active, 'web-browser', ['platform' => 'web']);
        $device($active, 'switched-off', ['is_active' => false, 'app_version_code' => 1]);
        $device($inactive, 'inactive-user', ['app_version_code' => 1]);

        $sentTo = [];
        $this->mock(FirebaseHttpV1Sender::class, function (MockInterface $mock) use (&$sentTo): void {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('send')->andReturnUsing(function (string $token, string $title, string $body, array $data) use (&$sentTo) {
                $sentTo[$token] = $data;

                return FirebasePushResult::sent('m');
            });
        });

        $report = app(AndroidReleasePushService::class)->send($release->fresh());

        $this->assertEqualsCanonicalizing(['behind', 'unknown-version'], array_keys($sentTo));
        $this->assertSame(2, $report['sent']);
        $this->assertSame('android-app-update', $sentTo['behind']['kind']);
        $this->assertSame('410', $sentTo['behind']['version_code']);
        $this->assertSame('/admin/android-app', $sentTo['behind']['action_url']);
    }

    public function test_a_stale_token_is_switched_off(): void
    {
        Queue::fake();
        $release = $this->draft();
        app(AndroidReleaseService::class)->publish($release);
        $user = User::factory()->create(['is_active' => true]);
        $device = PushDevice::query()->create([
            'user_id' => $user->getKey(), 'token' => 'old', 'token_hash' => hash('sha256', 'old'), 'platform' => 'android',
            'app' => PushDevice::APP_ERP, 'is_active' => true, 'app_version_code' => 1,
        ]);

        $this->mock(FirebaseHttpV1Sender::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('send')->andReturn(FirebasePushResult::stale('UNREGISTERED', 'gone'));
        });

        $report = app(AndroidReleasePushService::class)->send($release->fresh());

        $this->assertSame(1, $report['stale']);
        $this->assertFalse($device->fresh()->is_active);
    }

    public function test_nothing_is_sent_while_firebase_is_not_configured_or_for_a_draft(): void
    {
        $draft = $this->draft();

        $this->mock(FirebaseHttpV1Sender::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->andReturnFalse();
            $mock->shouldNotReceive('send');
        });

        $report = app(AndroidReleasePushService::class)->send($draft);

        $this->assertFalse($report['configured']);
        $this->assertSame(0, $report['sent']);
    }

    public function test_a_phone_registers_its_installed_version_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('admin.push-devices.store'), [
            'token' => 'fcm-token-'.str_repeat('a', 80), 'device_id' => 'installation-1', 'platform' => 'android', 'app_version' => '1.0+409',
        ])->assertCreated();

        $this->assertSame(409, PushDevice::query()->sole()->app_version_code);

        // A version without a build number, or a web registration, leaves it empty.
        $this->actingAs($user)->postJson(route('admin.push-devices.store'), [
            'token' => 'fcm-token-'.str_repeat('a', 80), 'device_id' => 'installation-1', 'platform' => 'android', 'app_version' => '1.21.0',
        ])->assertSuccessful();

        $this->assertNull(PushDevice::query()->sole()->app_version_code);
    }
}
