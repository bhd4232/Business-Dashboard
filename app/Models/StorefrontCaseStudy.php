<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A verified customer review with a page of its own (a case study) on the Next.js website (Tasneem move, step 2a): who
 * the customer is, the machine they bought, a rating, the headline, a summary and the full story, a portrait, up to
 * twelve photos with a caption and a tag, and one video. Staff write it under Site → Website content → Verified
 * reviews; only an approved one is served by `GET /api/v1/storefront/case-studies` and `/case-studies/{slug}`.
 */
class StorefrontCaseStudy extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_REJECTED => 'Rejected',
    ];

    public const VIDEO_YOUTUBE = 'youtube';

    public const VIDEO_DRIVE = 'drive';

    public const VIDEO_DIRECT = 'direct';

    public const VIDEO_TYPES = [
        self::VIDEO_YOUTUBE => 'YouTube',
        self::VIDEO_DRIVE => 'Google Drive',
        self::VIDEO_DIRECT => 'Video file',
    ];

    /** The most photos one case study holds (the website's own limit). */
    public const MAX_GALLERY = 12;

    public const MAX_CAPTION = 200;

    public const MAX_TAG = 40;

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['name', 'role', 'customer_company', 'location', 'machine_model', 'headline', 'summary', 'story', 'excerpt'];

    protected $fillable = [
        'company_id',
        'slug',
        'name',
        'role',
        'customer_company',
        'location',
        'district',
        'machine_model',
        'rating',
        'headline',
        'summary',
        'story',
        'excerpt',
        'person_image',
        'gallery',
        'video_type',
        'video_url',
        'video_path',
        'video_title',
        'video_thumbnail',
        'status',
        'translations',
        'sort_order',
    ];

    protected $casts = [
        'gallery' => 'array',
        'rating' => 'integer',
        'sort_order' => 'integer',
        'translations' => 'json:unicode',
    ];

    protected static function booted(): void
    {
        static::creating(function (StorefrontCaseStudy $study): void {
            $study->status ??= self::STATUS_PENDING;
            $study->rating ??= 5;
            $study->sort_order ??= 0;
        });

        static::saving(function (StorefrontCaseStudy $study): void {
            $study->slug = Str::of($study->slug ?: $study->name ?: 'review')->trim()->slug()->limit(120, '')->toString() ?: 'review';
            $study->rating = max(1, min(5, (int) ($study->rating ?: 5)));

            if (! array_key_exists((string) $study->status, self::STATUSES)) {
                $study->status = self::STATUS_PENDING;
            }

            if (! array_key_exists((string) $study->video_type, self::VIDEO_TYPES)) {
                $study->video_type = null;
            }

            $study->gallery = static::cleanGallery($study->gallery);
        });
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::STATUS_APPROVED);
    }

    /** The website's order: the owner's sort order, then the newest first. */
    public function scopeInWebsiteOrder(Builder $query): Builder
    {
        return $query->orderBy($this->qualifyColumn('sort_order'))->orderByDesc($this->qualifyColumn('id'));
    }

    /**
     * The photo list as stored: items with a picture, at most MAX_GALLERY, caption and tag cut to their limits.
     *
     * @return list<array{path: string, caption: ?string, tag: ?string}>|null
     */
    public static function cleanGallery(mixed $gallery): ?array
    {
        if (! is_array($gallery)) {
            return null;
        }

        $items = collect($gallery)
            ->filter(fn ($item): bool => is_array($item) && is_string($item['path'] ?? null) && trim($item['path']) !== '')
            ->map(fn (array $item): array => [
                'path' => trim($item['path']),
                'caption' => static::cut($item['caption'] ?? null, self::MAX_CAPTION),
                'tag' => static::cut($item['tag'] ?? null, self::MAX_TAG),
            ])
            ->take(self::MAX_GALLERY)
            ->values()
            ->all();

        return $items === [] ? null : $items;
    }

    private static function cut(mixed $value, int $length): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $length);
    }
}
