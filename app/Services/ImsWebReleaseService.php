<?php

namespace App\Services;

use App\Models\ImsWebRelease;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Keeps the builds of the IMS app's web version (ZamZam One for iPhone) and says which one /zamzam-one/ serves
 * (owner 2026-12-16, docs/mobile-app/WEB-IPHONE-PLAN.md Phase 4). CI hands over a zip of `:shared:webAppProduction`
 * after every push to `main`; it is unpacked, the big text files get a gzip copy (the app is about 26 MB unpacked,
 * about 7 MB gzipped, which matters on a phone's mobile data), and it goes live at once. The newest few earlier builds
 * are kept, so a super admin can switch back to one.
 */
class ImsWebReleaseService
{
    /** The zip CI sends is about 8 MB today; the server takes uploads up to 12 MB (docker/php.ini, nginx). */
    public const MAX_BUNDLE_BYTES = 12 * 1024 * 1024;

    /** Unpacked size and file count limits: only stop a wrong or hostile zip. */
    public const MAX_UNPACKED_BYTES = 150 * 1024 * 1024;

    public const MAX_FILES = 500;

    /** Earlier builds kept besides the live one. */
    public const KEEP_EARLIER = 5;

    /** The files every build must have (made by the webApp Gradle tasks in ims-app/shared/build.gradle.kts). */
    public const REQUIRED_FILES = ['index.html', 'sw.js', 'version.txt'];

    /** What a web build may contain, and the type each file is served with. */
    public const TYPES = [
        'html' => 'text/html; charset=utf-8',
        'mjs' => 'text/javascript; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'wasm' => 'application/wasm',
        'json' => 'application/json',
        'webmanifest' => 'application/manifest+json',
        'txt' => 'text/plain; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'woff2' => 'font/woff2',
        // Compose Multiplatform resources (composeResources/…): the app's strings in each language, one "type|key|base64" line
        // each, and vector drawables. The app reads them with fetch(), so they are served as plain data.
        'cvr' => 'text/plain; charset=utf-8',
        'xml' => 'application/xml',
    ];

    /** Files that shrink a lot with gzip; images and woff2 are compressed already. */
    public const GZIP_TYPES = ['html', 'mjs', 'js', 'wasm', 'json', 'webmanifest', 'txt', 'css', 'svg', 'ttf', 'otf', 'cvr', 'xml'];

    /** A path inside a build: plain names separated by "/", no "..", no hidden files. */
    public const PATH_PATTERN = '#^[A-Za-z0-9_][A-Za-z0-9._-]*(/[A-Za-z0-9_][A-Za-z0-9._-]*)*$#';

    /**
     * Stores a build and makes it live.
     *
     * @param  string  $zipPath  a file on this server (an upload's temporary file)
     *
     * @throws ValidationException when the file is not a web build of the app
     */
    public function store(
        string $zipPath,
        int $buildNumber,
        ?string $notes = null,
        ?string $gitCommit = null,
        ?User $by = null,
        string $source = ImsWebRelease::SOURCE_CI,
    ): ImsWebRelease {
        if ($buildNumber < 1) {
            throw ValidationException::withMessages(['build_number' => __('The build number must be a positive number.')]);
        }

        $size = is_file($zipPath) ? (int) filesize($zipPath) : 0;

        if ($size < 64 || $size > self::MAX_BUNDLE_BYTES) {
            throw ValidationException::withMessages(['bundle' => __('The file is not a web build of the app.')]);
        }

        $disk = Storage::disk(ImsWebRelease::DISK);
        $directory = ImsWebRelease::DIRECTORY.'/'.$buildNumber.'-'.Str::lower(Str::random(8));

        $summary = $this->unpack($zipPath, $disk->path($directory));

        try {
            $release = DB::transaction(function () use ($buildNumber, $directory, $summary, $zipPath, $notes, $gitCommit, $by, $source): ImsWebRelease {
                $existing = ImsWebRelease::query()->where('build_number', $buildNumber)->lockForUpdate()->first();
                $oldDirectory = $existing?->path;

                $release = ImsWebRelease::query()->updateOrCreate(
                    ['build_number' => $buildNumber],
                    [
                        'version' => $summary['version'],
                        'path' => $directory,
                        'file_count' => $summary['files'],
                        'total_size' => $summary['bytes'],
                        'bundle_sha256' => hash_file('sha256', $zipPath),
                        'notes' => filled($notes) ? mb_substr(trim((string) $notes), 0, 4000) : null,
                        'source' => $source,
                        'git_commit' => filled($gitCommit) ? mb_substr(trim((string) $gitCommit), 0, 64) : null,
                    ],
                );

                $this->makeLive($release, $by);

                if ($oldDirectory && $oldDirectory !== $directory) {
                    DB::afterCommit(fn () => Storage::disk(ImsWebRelease::DISK)->deleteDirectory($oldDirectory));
                }

                return $release;
            });
        } catch (\Throwable $exception) {
            $disk->deleteDirectory($directory);

            throw $exception;
        }

        $this->pruneEarlier();

        return $release->refresh();
    }

    /** Switches /zamzam-one/ to this build (back to an earlier one, too). Phones pick it up on their next open. */
    public function publish(ImsWebRelease $release, ?User $by = null): ImsWebRelease
    {
        if (! $release->filesExist()) {
            throw ValidationException::withMessages(['release' => __('The files of this build are missing on the server.')]);
        }

        DB::transaction(fn () => $this->makeLive($release, $by));

        return $release->refresh();
    }

    /**
     * The file on this server for a path under /zamzam-one/, with its type, or null.
     *
     * @return array{path: string, type: string, gzip: ?string}|null
     */
    public function file(ImsWebRelease $release, string $path): ?array
    {
        $path = $path === '' ? 'index.html' : $path;
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! preg_match(self::PATH_PATTERN, $path) || ! isset(self::TYPES[$extension])) {
            return null;
        }

        $disk = Storage::disk(ImsWebRelease::DISK);
        $relative = $release->path.'/'.$path;

        if (! $disk->exists($relative)) {
            return null;
        }

        return [
            'path' => $disk->path($relative),
            'type' => self::TYPES[$extension],
            'gzip' => $disk->exists($relative.'.gz') ? $disk->path($relative.'.gz') : null,
        ];
    }

    protected function makeLive(ImsWebRelease $release, ?User $by): void
    {
        ImsWebRelease::query()->live()->whereKeyNot($release->getKey())->update(['status' => ImsWebRelease::STATUS_KEPT]);

        $release->forceFill([
            'status' => ImsWebRelease::STATUS_LIVE,
            'published_at' => now(),
            'published_by' => $by?->getKey(),
        ])->save();
    }

    /**
     * Checks the zip and unpacks it into $target, adding a .gz copy of each large text file.
     *
     * @return array{version: string, files: int, bytes: int}
     */
    protected function unpack(string $zipPath, string $target): array
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages(['bundle' => __('The file is not a web build of the app.')]);
        }

        try {
            $entries = [];
            $bytes = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');

                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }

                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

                if (! preg_match(self::PATH_PATTERN, $name) || ! isset(self::TYPES[$extension])) {
                    throw ValidationException::withMessages(['bundle' => __('The web build contains a file that is not allowed: :file', ['file' => Str::limit($name, 80)])]);
                }

                $bytes += (int) ($stat['size'] ?? 0);
                $entries[$i] = $name;
            }

            if (count($entries) > self::MAX_FILES || $bytes > self::MAX_UNPACKED_BYTES) {
                throw ValidationException::withMessages(['bundle' => __('The web build is too large.')]);
            }

            foreach (self::REQUIRED_FILES as $required) {
                if (! in_array($required, $entries, true)) {
                    throw ValidationException::withMessages(['bundle' => __('The file is not a web build of the app.')]);
                }
            }

            $version = trim((string) $zip->getFromName('version.txt'));

            if (! preg_match('/^[A-Za-z0-9._-]{1,64}$/', $version)) {
                throw ValidationException::withMessages(['bundle' => __('The file is not a web build of the app.')]);
            }

            if (! is_dir($target) && ! mkdir($target, 0775, true) && ! is_dir($target)) {
                throw ValidationException::withMessages(['bundle' => __('The web build could not be saved on the server.')]);
            }

            try {
                foreach ($entries as $index => $name) {
                    $this->extractEntry($zip, $index, $target.'/'.$name);
                }
            } catch (\Throwable $exception) {
                $this->removeDirectory($target);

                throw $exception;
            }

            return ['version' => $version, 'files' => count($entries), 'bytes' => $bytes];
        } finally {
            $zip->close();
        }
    }

    protected function extractEntry(ZipArchive $zip, int $index, string $destination): void
    {
        $folder = dirname($destination);

        if (! is_dir($folder) && ! mkdir($folder, 0775, true) && ! is_dir($folder)) {
            throw ValidationException::withMessages(['bundle' => __('The web build could not be saved on the server.')]);
        }

        $in = $zip->getStream((string) $zip->getNameIndex($index));
        $out = fopen($destination, 'wb');

        if ($in === false || $out === false) {
            throw ValidationException::withMessages(['bundle' => __('The web build could not be saved on the server.')]);
        }

        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        $extension = strtolower(pathinfo($destination, PATHINFO_EXTENSION));

        if (in_array($extension, self::GZIP_TYPES, true) && filesize($destination) > 1024) {
            $this->gzipCopy($destination);
        }
    }

    /** Writes $file.gz in parts, so a 15 MB wasm file never sits in memory whole. Dropped when it does not shrink. */
    protected function gzipCopy(string $file): void
    {
        $in = fopen($file, 'rb');
        $out = gzopen($file.'.gz', 'wb9');

        if ($in === false || $out === false) {
            return;
        }

        while (! feof($in)) {
            $chunk = fread($in, 1024 * 1024);

            if ($chunk === false) {
                break;
            }

            gzwrite($out, $chunk);
        }

        fclose($in);
        gzclose($out);

        if (filesize($file.'.gz') >= filesize($file)) {
            unlink($file.'.gz');
        }
    }

    protected function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }

    protected function pruneEarlier(): void
    {
        $stale = ImsWebRelease::query()
            ->where('status', '!=', ImsWebRelease::STATUS_LIVE)
            ->orderByDesc('build_number')
            ->skip(self::KEEP_EARLIER)
            ->take(1000)
            ->get();

        foreach ($stale as $release) {
            Storage::disk(ImsWebRelease::DISK)->deleteDirectory((string) $release->path);
            $release->delete();
        }
    }
}
