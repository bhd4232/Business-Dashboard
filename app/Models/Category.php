<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use App\Support\StorefrontListingCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class Category extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['name', 'description', 'tagline', 'key_fact', 'tags'];

    /**
     * `parent_id`, `key_fact` and `tags` came with the Tasneem Knit website (Tasneem move, step 2a): a category may sit
     * under another one, and its card may show one short fact and a few labels (comma separated).
     */
    protected $fillable = ['company_id', 'parent_id', 'name', 'slug', 'description', 'tagline', 'key_fact', 'tags', 'image', 'icon', 'is_active', 'translations'];

    protected $casts = ['translations' => 'json:unicode'];

    protected static function booted(): void
    {
        static::saved(function (Category $category): void {
            Cache::forget("storefront-home:{$category->company_id}");
            StorefrontListingCache::forgetCompany($category->company_id);
        });
        static::deleted(function (Category $category): void {
            Cache::forget("storefront-home:{$category->company_id}");
            StorefrontListingCache::forgetCompany($category->company_id);
        });
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /** The category this one sits under (empty = a top-level category). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Categories go at most three levels deep: a main category, one under it and one under that (Gadgets → Fan →
     * Solar; owner decision 2026-12-18, replaces "one level"). The website's menu and filters follow the same tree.
     */
    public const MAX_DEPTH = 3;

    /**
     * The categories this one may be put under, as id => "Main › Sub": every category whose level leaves room for
     * this one and everything already under it, never the category itself or one of its own sub-categories.
     *
     * @return array<int, string>
     */
    public static function parentOptions(?self $record = null): array
    {
        $all = static::query()->get(['id', 'parent_id', 'name'])->keyBy('id');
        $excluded = $record?->getKey() ? [$record->getKey(), ...self::descendantIdsIn($all, $record->getKey())] : [];
        $levelsBelow = $record?->getKey() ? self::levelsBelowIn($all, $record->getKey()) : 0;
        $options = [];

        foreach ($all as $id => $category) {
            $path = self::pathIn($all, $id);

            if (in_array($id, $excluded, true) || count($path) + 1 + $levelsBelow > self::MAX_DEPTH) {
                continue;
            }

            $options[$id] = implode(' › ', $path);
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    /**
     * Ids of every category under $id, at any level (a broken loop in old data is stopped, never followed).
     *
     * @param  Collection<int, self>  $all  categories keyed by id
     * @return list<int>
     */
    public static function descendantIdsIn(Collection $all, int $id): array
    {
        $found = [];
        $frontier = [$id];

        for ($level = 0; $level < self::MAX_DEPTH && $frontier !== []; $level++) {
            $frontier = $all->filter(fn (self $category): bool => in_array((int) $category->parent_id, $frontier, true)
                && ! in_array((int) $category->getKey(), $found, true) && (int) $category->getKey() !== $id)
                ->keys()->map(fn ($key): int => (int) $key)->all();
            $found = [...$found, ...$frontier];
        }

        return $found;
    }

    /**
     * Names from the main category down to $id. A parent that is missing from $all ends the path there.
     *
     * @param  Collection<int, self>  $all  categories keyed by id
     * @return list<string>
     */
    public static function pathIn(Collection $all, int $id): array
    {
        $path = [];
        $current = $all->get($id);

        while ($current !== null && count($path) <= self::MAX_DEPTH) {
            array_unshift($path, (string) $current->name);
            $current = $current->parent_id ? $all->get($current->parent_id) : null;
        }

        return $path;
    }

    /**
     * @param  Collection<int, self>  $all  categories keyed by id
     */
    protected static function levelsBelowIn(Collection $all, int $id): int
    {
        $levels = 0;
        $frontier = [$id];

        while ($levels < self::MAX_DEPTH) {
            $frontier = $all->filter(fn (self $category): bool => in_array((int) $category->parent_id, $frontier, true))
                ->keys()->map(fn ($key): int => (int) $key)->all();

            if ($frontier === []) {
                break;
            }

            $levels++;
        }

        return $levels;
    }

    /**
     * The labels of `tags` in the visitor's language, split at commas, blanks dropped.
     *
     * @return list<string>
     */
    public function tagList(?string $locale = null): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) $this->translated('tags', $locale))),
            fn (string $tag): bool => $tag !== '',
        ));
    }
}
