<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * An article of the website's blog (Noor Solar move, step 5c). The text is Markdown. The website lists the published
 * ones, newest first, opens each by its slug and filters by tag.
 */
class StorefrontBlogPost extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    /** Words a reader gets through in a minute, for the "n min read" the website shows. */
    public const WORDS_PER_MINUTE = 200;

    /** Text with a Bangla version (HasTranslations). The author's name is kept as typed. */
    protected array $translatable = ['title', 'excerpt', 'content', 'cover_alt', 'tags', 'meta_title', 'meta_description'];

    protected $fillable = [
        'company_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'cover_image',
        'cover_alt',
        'tags',
        'author_name',
        'meta_title',
        'meta_description',
        'translations',
        'is_published',
        'published_at',
    ];

    protected $casts = [
        'translations' => 'json:unicode',
        'is_published' => 'boolean',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (StorefrontBlogPost $post): void {
            $post->slug = static::normalizeSlug($post->slug ?: $post->title);

            // The date the website prints is the day it went live, unless the author set another one.
            if ($post->is_published && $post->published_at === null) {
                $post->published_at = now();
            }
        });
    }

    /**
     * What the website lists: published posts whose publish date has come, newest first (the same time: the later one
     * first). A published post with a date in the future is scheduled: it appears from that moment (the old website's
     * "scheduled" status).
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_published'), true)
            ->where(fn (Builder $due) => $due
                ->whereNull($this->qualifyColumn('published_at'))
                ->orWhere($this->qualifyColumn('published_at'), '<=', now()))
            ->orderByDesc($this->qualifyColumn('published_at'))
            ->orderByDesc($this->qualifyColumn('id'));
    }

    /** The address part of the article's page: lower case, hyphens, at most 200 characters. */
    public static function normalizeSlug(?string $slug): string
    {
        return Str::of($slug ?: 'post')
            ->trim()
            ->slug()
            ->limit(200, '')
            ->toString() ?: 'post';
    }

    /** Published, but not yet live: its date is still to come. */
    public function isScheduled(): bool
    {
        return $this->is_published && $this->published_at !== null && $this->published_at->isFuture();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(StorefrontBlogComment::class);
    }

    /**
     * The tags of the post in the shown language as a clean list: the text is comma separated, and the Bangla list
     * falls back to the English one like every other text.
     *
     * @return list<string>
     */
    public function tagList(): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) $this->translated('tags'))),
            fn (string $tag): bool => $tag !== '',
        ));
    }

    /** Minutes to read the post in the shown language, at least one. */
    public function readingMinutes(): int
    {
        $words = preg_split('/\s+/u', trim((string) $this->translated('content')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return max(1, (int) ceil(count($words) / self::WORDS_PER_MINUTE));
    }
}
