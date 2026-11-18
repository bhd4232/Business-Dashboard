<?php

namespace App\Services;

use App\Jobs\SendAndroidReleasePushJob;
use App\Models\AndroidRelease;
use App\Models\User;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Keeps the APK builds the Android app can update itself from (owner request 2026-11-16). CI hands every build over as a
 * draft; a super admin publishes one; the app and the "App update" page then offer the latest published build.
 */
class AndroidReleaseService
{
    /** An APK is about 5 MB; this only stops a wrong file from being stored. */
    public const MAX_BYTES = 40 * 1024 * 1024;

    /** Drafts older than the newest this many are removed, so CI builds do not fill the disk. */
    public const KEEP_DRAFTS = 5;

    /**
     * @param  string  $localPath  a file on this server (an upload's temporary file)
     *
     * @throws ValidationException when the file is not an APK or the version was published already
     */
    public function store(
        string $localPath,
        int $versionCode,
        string $versionName,
        ?string $notes = null,
        ?string $gitCommit = null,
        string $source = AndroidRelease::SOURCE_CI,
    ): AndroidRelease {
        $this->assertLooksLikeApk($localPath);

        if ($versionCode < 1) {
            throw ValidationException::withMessages(['version_code' => __('The version code must be a positive number.')]);
        }

        $existing = AndroidRelease::query()->where('version_code', $versionCode)->first();

        if ($existing && ! $existing->isDraft()) {
            throw ValidationException::withMessages([
                'version_code' => __('Version :code was already published or retired and cannot be replaced.', ['code' => $versionCode]),
            ]);
        }

        $fileName = "zamzam-erp-{$versionCode}.apk";
        $path = Storage::disk(AndroidRelease::DISK)->putFileAs('android-releases', new File($localPath), $fileName);

        if ($path === false) {
            throw ValidationException::withMessages(['apk' => __('The APK could not be saved on the server.')]);
        }

        $release = AndroidRelease::query()->updateOrCreate(
            ['version_code' => $versionCode],
            [
                'version_name' => mb_substr(trim($versionName) !== '' ? trim($versionName) : (string) $versionCode, 0, 32),
                'apk_path' => $path,
                'apk_size' => (int) filesize($localPath),
                'apk_sha256' => hash_file('sha256', $localPath),
                'release_notes' => filled($notes) ? trim((string) $notes) : ($existing?->release_notes),
                'status' => AndroidRelease::STATUS_DRAFT,
                'source' => $source,
                'git_commit' => filled($gitCommit) ? mb_substr(trim((string) $gitCommit), 0, 64) : null,
            ],
        );

        $this->pruneDrafts();

        return $release;
    }

    /**
     * @throws ValidationException
     */
    public function publish(AndroidRelease $release, ?User $by = null, ?string $notes = null): AndroidRelease
    {
        if ($release->isPublished()) {
            return $release;
        }

        if (! $release->fileExists()) {
            throw ValidationException::withMessages(['release' => __('The APK file of this version is missing on the server. Upload it again.')]);
        }

        $latest = AndroidRelease::latestPublished();

        if ($latest && $release->version_code <= $latest->version_code) {
            throw ValidationException::withMessages([
                'release' => __('Version :code is already published. Only a newer version can be published.', ['code' => $latest->version_code]),
            ]);
        }

        DB::transaction(function () use ($release, $by, $notes): void {
            $release->forceFill([
                'status' => AndroidRelease::STATUS_PUBLISHED,
                'published_at' => now(),
                'published_by' => $by?->getKey(),
                'release_notes' => filled($notes) ? trim($notes) : $release->release_notes,
            ])->save();
        });

        SendAndroidReleasePushJob::dispatch($release->getKey())->afterCommit();

        return $release->refresh();
    }

    public function retire(AndroidRelease $release): AndroidRelease
    {
        if ($release->status !== AndroidRelease::STATUS_RETIRED) {
            $release->forceFill(['status' => AndroidRelease::STATUS_RETIRED])->save();
        }

        return $release;
    }

    /**
     * What the app and the update page need to know. `$installedCode` is the version code of the app on the phone; null
     * when the page is opened in a browser.
     *
     * @return array{update_available: bool, installed_version_code: ?int, latest: ?array<string, mixed>}
     */
    public function infoFor(?int $installedCode): array
    {
        $latest = AndroidRelease::latestPublished();

        if (! $latest || ! $latest->fileExists()) {
            return ['update_available' => false, 'installed_version_code' => $installedCode, 'latest' => null];
        }

        return [
            'update_available' => $installedCode !== null && $latest->version_code > $installedCode,
            'installed_version_code' => $installedCode,
            'latest' => [
                'version_code' => $latest->version_code,
                'version_name' => $latest->version_name,
                'size' => $latest->apk_size,
                'sha256' => $latest->apk_sha256,
                'notes' => $latest->release_notes,
                'published_at' => $latest->published_at?->toIso8601String(),
                'download_url' => $latest->signedDownloadUrl(),
            ],
        ];
    }

    protected function assertLooksLikeApk(string $path): void
    {
        $size = is_file($path) ? (int) filesize($path) : 0;

        if ($size < 1024 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['apk' => __('The file is not a valid APK.')]);
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['apk' => __('The file is not a valid APK.')]);
        }

        $valid = $zip->locateName('AndroidManifest.xml') !== false && $zip->locateName('classes.dex') !== false;
        $zip->close();

        if (! $valid) {
            throw ValidationException::withMessages(['apk' => __('The file is not a valid APK.')]);
        }
    }

    protected function pruneDrafts(): void
    {
        $stale = AndroidRelease::query()
            ->drafts()
            ->orderByDesc('version_code')
            ->skip(self::KEEP_DRAFTS)
            ->take(1000)
            ->get();

        foreach ($stale as $draft) {
            Storage::disk(AndroidRelease::DISK)->delete((string) $draft->apk_path);
            $draft->delete();
        }
    }
}
