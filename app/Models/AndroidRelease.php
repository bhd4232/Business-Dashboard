<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * One build of the Android app (APK) the ERP hands out for the in-app update. Global (not company-owned): there is one
 * app for every company. Never deleted by users; a build that should not be offered any more is "retired".
 */
class AndroidRelease extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_RETIRED = 'retired';

    public const SOURCE_CI = 'ci';

    public const SOURCE_MANUAL = 'manual';

    /** Where the APK files are kept (a private disk: a file is only handed out through a signed link). */
    public const DISK = 'local';

    protected $fillable = [
        'version_code',
        'version_name',
        'apk_path',
        'apk_size',
        'apk_sha256',
        'release_notes',
        'status',
        'published_at',
        'published_by',
        'source',
        'git_commit',
    ];

    protected function casts(): array
    {
        return [
            'version_code' => 'integer',
            'apk_size' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public static function latestPublished(): ?self
    {
        return static::query()->published()->orderByDesc('version_code')->first();
    }

    public function fileExists(): bool
    {
        return filled($this->apk_path) && Storage::disk(self::DISK)->exists($this->apk_path);
    }

    /** A link that works without a login for a short time, so the phone's own downloader can fetch the APK. */
    public function signedDownloadUrl(int $minutes = 15): string
    {
        return URL::temporarySignedRoute('android-app.download', now()->addMinutes($minutes), ['release' => $this->getKey()]);
    }
}
