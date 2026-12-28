<?php

namespace Tests\Feature;

use App\Filament\Resources\ImsWebReleases\ImsWebReleaseResource;
use App\Filament\Resources\ImsWebReleases\Pages\ListImsWebReleases;
use App\Models\ImsWebRelease;
use App\Models\User;
use App\Services\ImsWebReleaseService;
use App\Support\AndroidReleaseUploadToken;
use Filament\Facades\Filament;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Owner 2026-12-16 (docs/mobile-app/WEB-IPHONE-PLAN.md Phase 4): the IMS app's web version (ZamZam One for iPhone) is
 * served by the ERP at /zamzam-one/. CI uploads each build with the APK's upload token, it goes live at once, and a super
 * admin can switch back to an earlier kept build.
 */
class ImsWebAppReleaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake(ImsWebRelease::DISK);
    }

    /**
     * A zip shaped like `:shared:webAppProduction`'s output.
     *
     * @param  array<string, string>  $extra
     */
    private function bundle(string $version = 'abc123', array $extra = [], array $without = []): UploadedFile
    {
        $files = array_merge([
            'index.html' => '<!DOCTYPE html><html><head><title>ZamZam One</title></head><body>'.str_repeat('<!-- pad -->', 200).'</body></html>',
            'sw.js' => "const VERSION = '{$version}';\n".str_repeat("// pad\n", 300),
            'version.txt' => $version."\n",
            'zamzamone.mjs' => 'export default 1;'.str_repeat(' ', 4000),
            'zamzamone.wasm' => "\0asm\1\0\0\0".str_repeat("\0", 50000),
            'manifest.webmanifest' => '{"name":"ZamZam One"}',
            'icons/icon-192.png' => random_bytes(3000),
            // Like a real build: the Compose strings per language (the first real upload was refused over these), fonts, images.
            'composeResources/com.zamzamint.ims/values/strings.commonMain.cvr' => "version:0\nstring|action_log_in|TG9nIGlu\n",
            'composeResources/com.zamzamint.ims/values-bn/strings.commonMain.cvr' => "version:0\nstring|action_log_in|4Kay4KaX4KaH4Kao\n",
            'fonts/Urbanist.ttf' => random_bytes(2000),
            'images/hero.webp' => random_bytes(2000),
        ], $extra);

        foreach ($without as $name) {
            unset($files[$name]);
        }

        $path = tempnam(sys_get_temp_dir(), 'web');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return new UploadedFile($path, 'zamzam-one-web.zip', 'application/zip', null, true);
    }

    private function store(int $build = 100, string $version = 'abc123'): ImsWebRelease
    {
        return app(ImsWebReleaseService::class)->store($this->bundle($version)->getRealPath(), $build, 'notes', 'deadbeef');
    }

    /**
     * A GET that keeps the address exactly as written. Laravel's test client trims a trailing "/", so
     * `$this->get('/zamzam-one/')` would really ask for `/zamzam-one`, which a browser never does.
     *
     * @param  array<string, string>  $headers
     */
    private function page(string $address, array $headers = []): TestResponse
    {
        $url = str_starts_with($address, 'http') ? $address : 'http://localhost'.$address;
        $request = Request::create($url, 'GET', [], [], [], $this->transformHeadersToServerVars($headers));

        return TestResponse::fromBaseResponse($this->app->make(HttpKernel::class)->handle($request), $request);
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    public function test_ci_uploads_a_build_with_the_apk_upload_token_and_it_goes_live(): void
    {
        $data = ['bundle' => $this->bundle(), 'build_number' => 501, 'git_commit' => 'abc', 'notes' => 'First'];

        $this->post('/api/ims-web-releases', $data, ['Accept' => 'application/json'])->assertUnauthorized();
        $this->withToken('zzapk_wrong')->post('/api/ims-web-releases', $data, ['Accept' => 'application/json'])->assertUnauthorized();
        $this->assertSame(0, ImsWebRelease::query()->count());

        $token = AndroidReleaseUploadToken::generate();

        $this->withToken($token)->post('/api/ims-web-releases', ['bundle' => $this->bundle(), 'build_number' => 501, 'git_commit' => 'abc', 'notes' => 'First'], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('status', ImsWebRelease::STATUS_LIVE)
            ->assertJsonPath('version', 'abc123')
            ->assertJsonPath('files', 11);

        $release = ImsWebRelease::query()->sole();
        $this->assertTrue($release->isLive());
        $this->assertSame('First', $release->notes);
        Storage::disk(ImsWebRelease::DISK)->assertExists($release->path.'/index.html');
        Storage::disk(ImsWebRelease::DISK)->assertExists($release->path.'/icons/icon-192.png');
        // Large text files get a gzip copy; images do not.
        Storage::disk(ImsWebRelease::DISK)->assertExists($release->path.'/zamzamone.wasm.gz');
        Storage::disk(ImsWebRelease::DISK)->assertMissing($release->path.'/icons/icon-192.png.gz');
    }

    public function test_a_zip_that_is_not_a_web_build_is_refused(): void
    {
        $token = AndroidReleaseUploadToken::generate();

        $this->withToken($token)->post('/api/ims-web-releases', ['bundle' => $this->bundle(without: ['sw.js']), 'build_number' => 1], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('bundle');

        $this->withToken($token)->post('/api/ims-web-releases', ['bundle' => UploadedFile::fake()->createWithContent('x.zip', str_repeat('not a zip ', 50)), 'build_number' => 1], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('bundle');

        $this->assertSame(0, ImsWebRelease::query()->count());
    }

    public function test_paths_that_leave_the_build_and_unknown_file_types_are_refused(): void
    {
        $service = app(ImsWebReleaseService::class);

        foreach (['../evil.html', '.env.js', 'a/../../b.js', 'run.php', 'x.sh'] as $bad) {
            try {
                $service->store($this->bundle(extra: [$bad => 'bad'])->getRealPath(), 7);
                $this->fail("{$bad} was accepted");
            } catch (ValidationException) {
                // expected
            }
        }

        $this->assertSame(0, ImsWebRelease::query()->count());
        $this->assertSame([], Storage::disk(ImsWebRelease::DISK)->allFiles());
    }

    public function test_the_live_build_is_served_with_the_right_types_and_revalidation(): void
    {
        $this->page('/zamzam-one/')->assertNotFound();

        $this->store();

        $redirect = $this->page('/zamzam-one?x=1');
        $redirect->assertStatus(301);
        // Exactly with the "/": the app's files are addressed relative to the folder.
        $this->assertSame('/zamzam-one/?x=1', $redirect->headers->get('Location'));

        $index = $this->page('/zamzam-one/');
        $index->assertOk();
        $this->assertStringStartsWith('text/html', (string) $index->headers->get('Content-Type'));
        $this->assertStringContainsString('no-cache', (string) $index->headers->get('Cache-Control'));
        $this->assertStringContainsString('ZamZam One', $index->streamedContent());
        // The web app scans QR codes with the camera: allowed here (only on this site), never on the ERP's pages.
        $this->assertSame('geolocation=(), microphone=(), camera=(self)', $index->headers->get('Permissions-Policy'));
        // App files need no session: no cookie is set.
        $this->assertSame([], $index->headers->getCookies());

        $this->assertSame('application/wasm', $this->page('/zamzam-one/zamzamone.wasm')->headers->get('Content-Type'));
        $this->assertStringStartsWith('text/javascript', (string) $this->page('/zamzam-one/sw.js')->headers->get('Content-Type'));
        $this->assertSame('application/manifest+json', $this->page('/zamzam-one/manifest.webmanifest')->headers->get('Content-Type'));
        $this->assertSame('image/png', $this->page('/zamzam-one/icons/icon-192.png')->headers->get('Content-Type'));
        $strings = $this->page('/zamzam-one/composeResources/com.zamzamint.ims/values-bn/strings.commonMain.cvr');
        $strings->assertOk();
        $this->assertStringStartsWith('text/plain', (string) $strings->headers->get('Content-Type'));
        $this->assertStringContainsString('string|action_log_in|', $strings->streamedContent());

        $etag = (string) $index->headers->get('ETag');
        $this->assertNotSame('', $etag);
        $this->page('/zamzam-one/', ['If-None-Match' => $etag])->assertStatus(304);

        $this->page('/zamzam-one/missing.js')->assertNotFound();
        $this->page('/zamzam-one/..%2F..%2F.env')->assertNotFound();
    }

    public function test_a_browser_that_accepts_gzip_gets_the_small_copy(): void
    {
        $release = $this->store();

        $response = $this->page('/zamzam-one/zamzamone.wasm', ['Accept-Encoding' => 'gzip, deflate, br']);

        $response->assertOk();
        $this->assertSame('gzip', $response->headers->get('Content-Encoding'));
        $this->assertSame('application/wasm', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Accept-Encoding', (string) $response->headers->get('Vary'));
        $this->assertSame(
            Storage::disk(ImsWebRelease::DISK)->get($release->path.'/zamzamone.wasm'),
            gzdecode($response->streamedContent()),
        );

        $plain = $this->page('/zamzam-one/zamzamone.wasm', ['Accept-Encoding' => 'identity']);
        $this->assertNull($plain->headers->get('Content-Encoding'));
        $this->assertNotSame($response->headers->get('ETag'), $plain->headers->get('ETag'));
    }

    public function test_a_new_build_goes_live_and_the_ones_before_it_are_kept_then_pruned(): void
    {
        $first = $this->store(100, 'v100');
        $second = $this->store(101, 'v101');

        $this->assertFalse($first->refresh()->isLive());
        $this->assertTrue($second->refresh()->isLive());
        $this->assertSame($second->getKey(), ImsWebRelease::current()?->getKey());
        $this->assertStringContainsString('v101', (string) $this->page('/zamzam-one/')->headers->get('ETag'));

        foreach (range(102, 110) as $build) {
            $this->store($build, "v{$build}");
        }

        // The live one plus the newest five before it.
        $this->assertSame(1 + ImsWebReleaseService::KEEP_EARLIER, ImsWebRelease::query()->count());
        $this->assertNull(ImsWebRelease::query()->find($first->getKey()));
        Storage::disk(ImsWebRelease::DISK)->assertMissing($first->path.'/index.html');
    }

    public function test_the_same_build_number_replaces_its_files(): void
    {
        $first = $this->store(200, 'one');
        $again = $this->store(200, 'two');

        $this->assertSame($first->getKey(), $again->getKey());
        $this->assertSame('two', $again->version);
        $this->assertTrue($again->isLive());
        $this->assertNotSame($first->path, $again->path);
        Storage::disk(ImsWebRelease::DISK)->assertMissing($first->path.'/index.html');
        Storage::disk(ImsWebRelease::DISK)->assertExists($again->path.'/index.html');
    }

    public function test_the_hosts_can_be_limited(): void
    {
        $this->store();

        config(['ims.web_app_hosts' => 'app.example.test']);

        $this->page('http://other.example.test/zamzam-one/')->assertNotFound();
        $this->page('http://app.example.test/zamzam-one/')->assertOk();
    }

    public function test_only_a_super_admin_has_the_list_and_can_switch_back_to_an_earlier_build(): void
    {
        Filament::setCurrentPanel('admin');
        $earlier = $this->store(300, 'v300');
        $live = $this->store(301, 'v301');

        $this->actingAs(User::factory()->create(['role' => 'manager', 'is_active' => true]));
        $this->assertFalse(ImsWebReleaseResource::canViewAny());

        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $this->assertTrue(ImsWebReleaseResource::canViewAny());
        // Nothing is deleted from here.
        $this->assertFalse(ImsWebReleaseResource::canDelete($earlier));

        Livewire::actingAs($admin)->test(ListImsWebReleases::class)
            ->assertCanSeeTableRecords([$earlier, $live])
            ->callTableAction('makeLive', $earlier)
            ->assertNotified();

        $this->assertTrue($earlier->refresh()->isLive());
        $this->assertFalse($live->refresh()->isLive());
        $this->assertSame($admin->getKey(), $earlier->published_by);
        $this->assertStringContainsString('v300', (string) $this->page('/zamzam-one/')->headers->get('ETag'));
    }
}
