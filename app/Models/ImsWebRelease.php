<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One build of the IMS app's web version (ZamZam One for iPhone), served at /zamzam-one/ (owner 2026-12-16,
 * docs/mobile-app/WEB-IPHONE-PLAN.md Phase 4). Exactly one build is "live"; the others are kept so a super admin can
 * switch back. Global (not company-owned): one app for every company. Never deleted by users; old kept builds are
 * removed by App\Services\ImsWebReleaseService when newer ones arrive.
 */
class ImsWebRelease extends Model
{
    public const STATUS_LIVE = 'live';

    public const STATUS_KEPT = 'kept';

    public const SOURCE_CI = 'ci';

    /** A private disk: the files are only handed out by App\Http\Controllers\ImsWebAppController. */
    public const DISK = 'local';

    public const DIRECTORY = 'ims-web-releases';

    protected $fillable = [
        'build_number',
        'version',
        'path',
        'file_count',
        'total_size',
        'bundle_sha256',
        'notes',
        'status',
        'published_at',
        'published_by',
        'source',
        'git_commit',
    ];

    protected function casts(): array
    {
        return [
            'build_number' => 'integer',
            'file_count' => 'integer',
            'total_size' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_LIVE);
    }

    public function isLive(): bool
    {
        return $this->status === self::STATUS_LIVE;
    }

    public static function current(): ?self
    {
        return static::query()->live()->orderByDesc('published_at')->orderByDesc('id')->first();
    }

    public function filesExist(): bool
    {
        return filled($this->path) && Storage::disk(self::DISK)->exists($this->path.'/index.html');
    }
}
