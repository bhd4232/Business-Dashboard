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
