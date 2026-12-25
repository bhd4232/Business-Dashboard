<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\DeploymentError;
use App\Services\StorageTidy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class StorageTidyTest extends TestCase
{
    use RefreshDatabase;

    private string $scratch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scratch = storage_path('framework/testing/storage-tidy-'.uniqid());
        File::ensureDirectoryExists($this->scratch);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->scratch);

        parent::tearDown();
    }

    private function folder(string $name): string
    {
        File::ensureDirectoryExists($this->scratch.'/'.$name);

        return $this->scratch.'/'.$name;
    }

    private function fileAged(string $path, string $contents, int $hoursOld): string
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $contents);
        touch($path, now()->subHours($hoursOld)->getTimestamp());

        return $path;
    }

    private function useFileCache(): void
    {
        Config::set('cache.default', 'file');
        Config::set('cache.stores.file.path', $this->folder('cache'));
        app('cache')->forgetDriver('file');
    }

    public function test_the_file_cache_loses_only_what_has_expired(): void
    {
        $this->useFileCache();

        Cache::put('short', 'x', 60);
        Cache::put('live', 'y', 3600);
        // An "already sent" marker kept for two days: old on disk, but still wanted.
        Cache::put('sent-marker', true, now()->addDays(2));
        Cache::forever('generation', 7);
        File::put($this->scratch.'/cache/.gitignore', "*\n");

        $this->travel(2)->minutes();

        // The marker's file is three days old by its modified time: its age alone must not matter.
        foreach (File::allFiles($this->scratch.'/cache') as $file) {
            touch($file->getPathname(), now()->subDays(3)->getTimestamp());
        }

        $result = app(StorageTidy::class)->run()['cache'];

        $this->assertSame(1, $result['files'], 'only the expired entry goes');
        $this->assertNull(Cache::get('short'));
        $this->assertSame('y', Cache::get('live'));
        $this->assertTrue(Cache::get('sent-marker'));
        $this->assertSame(7, Cache::get('generation'));
        $this->assertFileExists($this->scratch.'/cache/.gitignore');
    }

    public function test_a_file_that_is_not_a_cache_entry_goes_only_after_a_day(): void
    {
        $this->useFileCache();
        $recent = $this->fileAged($this->scratch.'/cache/aa/recent', 'not an entry', 2);
        $old = $this->fileAged($this->scratch.'/cache/aa/old', 'not an entry', 30);

        app(StorageTidy::class)->run();

        $this->assertFileExists($recent);
        $this->assertFileDoesNotExist($old);
    }

    public function test_the_database_cache_loses_its_expired_rows_and_locks(): void
    {
        Config::set('cache.default', 'database');
        DB::table('cache')->insert([
            ['key' => 'old', 'value' => 's:1:"x";', 'expiration' => now()->subHour()->getTimestamp()],
            ['key' => 'live', 'value' => 's:1:"x";', 'expiration' => now()->addHour()->getTimestamp()],
        ]);
        DB::table('cache_locks')->insert([
            ['key' => 'old-lock', 'owner' => 'a', 'expiration' => now()->subHour()->getTimestamp()],
            ['key' => 'live-lock', 'owner' => 'a', 'expiration' => now()->addHour()->getTimestamp()],
        ]);

        $result = app(StorageTidy::class)->run()['cache'];

        $this->assertSame(2, $result['files']);
        $this->assertSame(['live'], DB::table('cache')->pluck('key')->all());
        $this->assertSame(['live-lock'], DB::table('cache_locks')->pluck('key')->all());
    }

    public function test_a_redis_cache_is_left_to_expire_by_itself(): void
    {
        Config::set('cache.default', 'array');

        $result = app(StorageTidy::class)->run()['cache'];

        $this->assertSame(0, $result['files']);
        $this->assertStringContainsString('expires its own entries', $result['note']);
    }

    public function test_compiled_views_older_than_a_day_go_and_newer_ones_stay(): void
    {
        Config::set('view.compiled', $this->folder('views'));
        $old = $this->fileAged($this->scratch.'/views/old.php', '<?php', 30);
        $new = $this->fileAged($this->scratch.'/views/new.php', '<?php', 3);

        $result = app(StorageTidy::class)->run()['views'];

        $this->assertSame(1, $result['files']);
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($new);
    }

    public function test_a_dry_run_only_counts(): void
    {
        Config::set('view.compiled', $this->folder('views'));
        $old = $this->fileAged($this->scratch.'/views/old.php', '<?php', 30);

        $this->artisan('storage:tidy', ['--dry-run' => true])->expectsOutputToContain('Would remove')->assertExitCode(0);

        $this->assertFileExists($old);
        $this->assertSame(1, app(StorageTidy::class)->run(dryRun: true)['views']['files']);
    }

    public function test_file_sessions_go_after_their_lifetime_plus_a_day_and_only_when_kept_in_files(): void
    {
        Config::set('session.driver', 'file');
        Config::set('session.lifetime', 120);
        Config::set('session.files', $this->folder('sessions'));
        $expired = $this->fileAged($this->scratch.'/sessions/expired', 'x', 30);
        $active = $this->fileAged($this->scratch.'/sessions/active', 'x', 5);

        app(StorageTidy::class)->run();

        $this->assertFileDoesNotExist($expired);
        $this->assertFileExists($active);

        Config::set('session.driver', 'database');
        $kept = $this->fileAged($this->scratch.'/sessions/kept', 'x', 90);

        $this->assertStringContainsString('not kept in files', app(StorageTidy::class)->run()['sessions']['note']);
        $this->assertFileExists($kept);
    }

    public function test_leftover_temporary_uploads_older_than_a_day_go(): void
    {
        Config::set('filesystems.disks.livewire-tmp.root', $this->folder('private'));
        Config::set('livewire.temporary_file_upload.disk', 'livewire-tmp');
        Config::set('livewire.temporary_file_upload.directory', 'livewire-tmp');
        $old = $this->fileAged($this->scratch.'/private/livewire-tmp/old.png', 'x', 30);
        $new = $this->fileAged($this->scratch.'/private/livewire-tmp/new.png', 'x', 2);

        app(StorageTidy::class)->run();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($new);
    }

    public function test_old_daily_logs_go_and_a_huge_single_log_is_renamed_so_it_can_age_out(): void
    {
        Config::set('housekeeping.logs_path', $this->folder('logs'));
        Config::set('housekeeping.log_keep_days', 14);
        Config::set('housekeeping.log_rotate_mb', 1);
        $oldDaily = $this->fileAged($this->scratch.'/logs/laravel-2020-01-01.log', 'x', 24 * 20);
        $recentDaily = $this->fileAged($this->scratch.'/logs/laravel-2026-12-19.log', 'x', 24);
        $other = $this->fileAged($this->scratch.'/logs/worker.log', 'x', 24 * 40);
        $single = $this->scratch.'/logs/laravel.log';
        File::put($single, str_repeat('a', 1024 * 1024 + 10));

        app(StorageTidy::class)->run();

        $this->assertFileDoesNotExist($oldDaily);
        $this->assertFileExists($recentDaily);
        $this->assertFileExists($other, 'only laravel-*.log files are ours to age out');
        $this->assertFileDoesNotExist($single);
        $this->assertCount(1, glob($this->scratch.'/logs/laravel-'.now()->format('Y-m-d').'-*.log') ?: []);
    }

    public function test_one_area_failing_does_not_stop_the_others(): void
    {
        Config::set('cache.default', 'database');
        Config::set('cache.stores.database.table', 'no_such_table');
        Config::set('view.compiled', $this->folder('views'));
        $old = $this->fileAged($this->scratch.'/views/old.php', '<?php', 30);

        $results = app(StorageTidy::class)->run();

        $this->assertArrayHasKey('error', $results['cache']);
        $this->assertSame(1, $results['views']['files']);
        $this->assertFileDoesNotExist($old);
        $this->artisan('storage:tidy')->assertExitCode(1);
        $this->assertSame(1, DeploymentError::query()->where('source', 'storage:tidy')->count());
    }

    public function test_a_nearly_full_disk_alerts_once_then_reminds_and_starts_over_after_it_recovers(): void
    {
        Config::set('housekeeping.disk.warn_free_percent', 101);

        $this->artisan('storage:check')->assertExitCode(1);
        Cache::flush();
        $this->artisan('storage:check')->assertExitCode(1);

        $this->assertSame(1, DeploymentError::query()->where('source', 'storage:disk-low')->count(), 'not again while the first is recent');
        $this->assertStringContainsString('The disk is nearly full', (string) DeploymentError::query()->value('message'));

        $this->travel(13)->hours();
        $this->artisan('storage:check')->assertExitCode(1);
        $this->assertSame(2, DeploymentError::query()->where('source', 'storage:disk-low')->count(), 'a reminder after twelve hours');

        Config::set('housekeeping.disk.warn_free_percent', 0);
        Config::set('housekeeping.disk.warn_free_mb', 0);
        $this->artisan('storage:check')->assertExitCode(0);
        $this->assertEmpty(AppSetting::getValue('storage_disk_alerted_at'));
    }

    public function test_the_clean_up_and_the_disk_check_are_scheduled(): void
    {
        // The schedule is defined when the console kernel boots.
        $this->artisan('schedule:list')->expectsOutputToContain('storage:tidy')->assertSuccessful();

        $tidy = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'storage:tidy'));
        $check = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'storage:check'));

        $this->assertSame('20 4 * * *', $tidy->expression);
        $this->assertTrue($tidy->withoutOverlapping);
        $this->assertTrue($tidy->runInBackground);
        $this->assertSame('25 * * * *', $check->expression);
    }
}
