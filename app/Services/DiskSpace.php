<?php

namespace App\Services;

use Illuminate\Support\Number;
use Symfony\Component\Finder\Finder;

/**
 * How full the disk the app writes to (storage/) is, and what is using it. Read by
 * storage:check, which tells the Super Admins before the disk is full: a full disk stops a
 * backup half-way, a login (sessions) and every upload.
 */
class DiskSpace
{
    /** Folders worth naming in an alert, relative to storage/. */
    private const FOLDERS = [
        'app/private/backups/app',
        'app/private/backups/database',
        'app/private/backups/tmp',
        'app/public',
        'app/private/companies',
        'logs',
        'framework/cache',
        'framework/sessions',
        'framework/views',
    ];

    public function __construct(protected ?string $path = null) {}

    /** @return array{total: int, free: int, percent_free: float}|null null when the server does not say */
    public function snapshot(): ?array
    {
        $path = $this->path ?? storage_path();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if ($total === false || $free === false || $total <= 0) {
            return null;
        }

        return ['total' => (int) $total, 'free' => (int) $free, 'percent_free' => round($free / $total * 100, 1)];
    }

    /** @param  array{total: int, free: int, percent_free: float}  $snapshot */
    public function isLow(array $snapshot): bool
    {
        return $snapshot['percent_free'] < (int) config('housekeeping.disk.warn_free_percent', 15)
            || $snapshot['free'] < (int) config('housekeeping.disk.warn_free_mb', 2048) * 1024 * 1024;
    }

    /**
     * The biggest folders, largest first, as "folder size" for a message. Walks the folders,
     * so it is only called when there is something to report.
     *
     * @return array<int, string>
     */
    public function largestFolders(int $limit = 5): array
    {
        $root = rtrim($this->path ?? storage_path(), '/');
        $sizes = [];

        foreach (self::FOLDERS as $folder) {
            $directory = $root.'/'.$folder;

            if (! is_dir($directory)) {
                continue;
            }

            $sizes[$folder] = $this->size($directory);
        }

        arsort($sizes);

        return collect($sizes)
            ->filter(fn (int $bytes): bool => $bytes > 0)
            ->take($limit)
            ->map(fn (int $bytes, string $folder): string => "storage/{$folder} ".Number::fileSize($bytes, precision: 1))
            ->values()
            ->all();
    }

    protected function size(string $directory): int
    {
        $bytes = 0;

        foreach (Finder::create()->files()->ignoreDotFiles(false)->in($directory) as $file) {
            $bytes += (int) $file->getSize();
        }

        return $bytes;
    }
}
