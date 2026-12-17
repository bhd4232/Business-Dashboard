<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ListedOnWebsite;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A finished job the company shows on the website as a reference: where, for whom, how big, what was supplied (Noor
 * Solar move, step 5b). The website lists the active ones and opens each one by its slug.
 */
class StorefrontProject extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use ListedOnWebsite;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    /** Text with a Bangla version (HasTranslations). The completion date is a plain "2024" or "Q3 2024" and is not translated. */
    protected array $translatable = ['title', 'client_name', 'location', 'project_type', 'products_supplied', 'capacity', 'summary'];

    protected $fillable = [
        'company_id',
        'title',
        'slug',
        'client_name',
        'location',
        'project_type',
        'products_supplied',
        'capacity',
        'completion_date',
        'summary',
        'image',
        'media_type',
        'video_path',
        'video_url',
        'thumbnail',
        'category_id',
        'translations',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'translations' => 'json:unicode',
    ];

    /**
     * Tasneem move, step 2a: the website's gallery of installations is kept here too. A project's main medium is a
     * picture (`image`, every project before) or a video (an uploaded file or a link, with a still picture).
     */
    public const MEDIA_IMAGE = 'image';

    public const MEDIA_VIDEO = 'video';

    public const MEDIA_TYPES = [
        self::MEDIA_IMAGE => 'Picture',
        self::MEDIA_VIDEO => 'Video',
    ];

    protected static function booted(): void
    {
        static::creating(function (StorefrontProject $project): void {
            $project->media_type ??= self::MEDIA_IMAGE;
        });

        static::saving(function (StorefrontProject $project): void {
            $project->slug = static::normalizeSlug($project->slug ?: $project->title);

            if (! array_key_exists((string) $project->media_type, self::MEDIA_TYPES)) {
                $project->media_type = self::MEDIA_IMAGE;
            }
        });
    }

    /** The machine category the installation belongs to (the gallery's "related category"). */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function isVideo(): bool
    {
        return $this->media_type === self::MEDIA_VIDEO;
    }

    /** The address part of the project page: lower case, hyphens, at most 120 characters. */
    public static function normalizeSlug(?string $slug): string
    {
        return Str::of($slug ?: 'project')
            ->trim()
            ->slug()
            ->limit(120, '')
            ->toString() ?: 'project';
    }
}
