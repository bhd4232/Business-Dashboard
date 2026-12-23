<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * The daily clean-up that keeps the disk from filling with files nobody reads again
 * (storage:tidy). Only things the app rebuilds or no longer needs are touched:
 *
 * - Cache entries that have EXPIRED. Not every entry older than a day: the app keeps
 *   "already sent" markers for 2 to 30 days so a customer is never sent the same SMS or
 *   e-mail twice, and dropping those early would send them again. The file cache never
 *   removes an expired entry nobody asks for again (a page cache of another generation,
 *   a rate-limit counter), so they pile up; this is what removes them. A Redis cache
 *   expires its own entries and is left alone.
 * - Compiled views, leftover temporary uploads, file sessions past their lifetime and old
 *   log files.
 *
 * Each area is independent: one that fails does not stop the others.
 */
class StorageTidy
{
    /**
     * @return array<string, array{files: int, bytes: int, note?: string, error?: string}>
     */
    public function run(bool $dryRun = false): array
    {
        $areas = [
            'cache' => fn (): array => $this->tidyCache($dryRun),
            'views' => fn (): array => $this->deleteOlderThan((string) config('view.compiled'), (int) config('housekeeping.views_hours', 24) * 3600, $dryRun),
            'sessions' => fn (): array => $this->tidySessions($dryRun),
            'livewire-tmp' => fn (): array => $this->tidyLivewireUploads($dryRun),
            'logs' => fn (): array => $this->tidyLogs($dryRun),
        ];

        $results = [];

        foreach ($areas as $name => $tidy) {
            try {
                $results[$name] = $tidy();
            } catch (Throwable $exception) {
                $results[$name] = ['files' => 0, 'bytes' => 0, 'error' => $exception->getMessage()];
            }
        }

        return $results;
    }

    /** @return array{files: int, bytes: int, note?: string} */
    protected function tidyCache(bool $dryRun): array
    {
        $store = (string) config('cache.default');
        $driver = (string) config("cache.stores.{$store}.driver");

        if ($driver === 'database') {
            return $this->tidyDatabaseCache($store, $dryRun);
        }

        if ($driver !== 'file') {
            return ['files' => 0, 'bytes' => 0, 'note' => "the {$driver} cache expires its own entries"];
        }

        $path = (string) config("cache.stores.{$store}.path");
        $now = now()->getTimestamp();
        $files = 0;
        $bytes = 0;

        foreach ($this->files($path) as $file) {
            if (! $this->cacheFileIsDead($file->getPathname(), $now)) {
                continue;
            }

            $size = (int) $file->getSize();

            if ($dryRun || @unlink($file->getPathname())) {
                $files++;
                $bytes += $size;
            }
        }

        return ['files' => $files, 'bytes' => $bytes];
    }

    /** @return array{files: int, bytes: int} */
    protected function tidyDatabaseCache(string $store, bool $dryRun): array
    {
        $connection = config("cache.stores.{$store}.connection");
        $removed = 0;

        foreach ([config("cache.stores.{$store}.table", 'cache'), config("cache.stores.{$store}.lock_table") ?: 'cache_locks'] as $table) {
            $query = DB::connection($connection)->table($table)->where('expiration', '<=', now()->getTimestamp());

            $removed += $dryRun ? $query->count() : $query->delete();
        }

        return ['files' => $removed, 'bytes' => 0, 'note' => 'rows'];
    }

    /**
     * A file cache entry starts with its expiry time (10 digits). A file that does not is
     * not ours to read, so it only goes once it is over a day old.
     */
    protected function cacheFileIsDead(string $path, int $now): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 10);
        fclose($handle);

        if (strlen($head) === 10 && ctype_digit($head)) {
            return (int) $head <= $now;
        }

        return (int) @filemtime($path) < $now - 86400;
    }

    /** @return array{files: int, bytes: int, note?: string} */
    protected function tidySessions(bool $dryRun): array
    {
        if (config('session.driver') !== 'file') {
            return ['files' => 0, 'bytes' => 0, 'note' => 'sessions are not kept in files'];
        }

        $seconds = ((int) config('session.lifetime', 120) * 60) + ((int) config('housekeeping.sessions_extra_hours', 24) * 3600);

        return $this->deleteOlderThan((string) config('session.files'), $seconds, $dryRun);
    }

    /** @return array{files: int, bytes: int, note?: string} */
    protected function tidyLivewireUploads(bool $dryRun): array
    {
        $disk = (string) config('livewire.temporary_file_upload.disk', 'livewire-tmp');

        if (config("filesystems.disks.{$disk}.driver") !== 'local') {
            return ['files' => 0, 'bytes' => 0, 'note' => 'the uploads are not on a local disk'];
        }

        $directory = Storage::disk($disk)->path((string) config('livewire.temporary_file_upload.directory', 'livewire-tmp'));

        return $this->deleteOlderThan($directory, (int) config('housekeeping.livewire_tmp_hours', 24) * 3600, $dryRun);
    }

    /** @return array{files: int, bytes: int} */
    protected function tidyLogs(bool $dryRun): array
    {
        $directory = rtrim((string) config('housekeeping.logs_path', storage_path('logs')), '/');
        $rotateAt = (int) config('housekeeping.log_rotate_mb', 100) * 1024 * 1024;
        $single = $directory.'/laravel.log';

        if (! $dryRun && $rotateAt > 0 && is_file($single) && (int) @filesize($single) > $rotateAt) {
            @rename($single, $directory.'/laravel-'.now()->format('Y-m-d-His').'.log');
        }

        $old = $this->deleteOlderThan($directory, max(1, (int) config('housekeeping.log_keep_days', 14)) * 86400, $dryRun, 'laravel-*.log');

        return ['files' => $old['files'], 'bytes' => $old['bytes']];
    }

    /**
     * Deletes the files in $directory (and below) last changed more than $seconds ago.
     *
     * @return array{files: int, bytes: int}
     */
    protected function deleteOlderThan(string $directory, int $seconds, bool $dryRun, string $pattern = '*'): array
    {
        $limit = now()->getTimestamp() - $seconds;
        $files = 0;
        $bytes = 0;

        foreach ($this->files($directory, $pattern) as $file) {
            if ($file->getMTime() >= $limit) {
                continue;
            }

            $size = (int) $file->getSize();

            if ($dryRun || @unlink($file->getPathname())) {
                $files++;
                $bytes += $size;
            }
        }

        return ['files' => $files, 'bytes' => $bytes];
    }

    /**
     * One file at a time (a cache folder can hold a few hundred thousand), never the dot
     * files that keep the folders in git.
     *
     * @return iterable<\Symfony\Component\Finder\SplFileInfo>
     */
    protected function files(string $directory, string $pattern = '*'): iterable
    {
        if ($directory === '' || ! is_dir($directory)) {
            return [];
        }

        return Finder::create()->files()->in($directory)->name($pattern);
    }
}
