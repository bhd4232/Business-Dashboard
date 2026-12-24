<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 3 CMS: one page a reseller wrote for their own store. It is
 * only ever shown on that reseller's store (see PageController), never
 * on the main store or another reseller's store. Content is plain text
 * paragraphs -- no HTML is stored or rendered.
 */
class ResellerStorePage extends Model
{
    use BelongsToCompany;

    /** Slugs the built-in About / Privacy / Contact pages already own. */
    public const RESERVED_SLUGS = ['about', 'about-us', 'privacy', 'privacy-policy', 'contact', 'contact-us'];

    protected $fillable = [
        'company_id',
        'reseller_customer_id',
        'title',
        'slug',
        'content',
        'is_published',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ResellerStorePage $page): void {
            $page->slug = StorefrontPage::normalizeSlug($page->slug ?: $page->title);
        });
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'reseller_customer_id');
    }

    /** This reseller's published page at $slug, or null. Never another reseller's. */
    public static function publishedFor(Customer $reseller, string $slug): ?self
    {
        return static::query()
            ->withoutGlobalScopes()
            ->where('company_id', $reseller->company_id)
            ->where('reseller_customer_id', $reseller->getKey())
            ->where('slug', StorefrontPage::normalizeSlug($slug))
            ->where('is_published', true)
            ->first();
    }

    public function scopeForReseller(Builder $query, Customer $reseller): Builder
    {
        return $query->where('reseller_customer_id', $reseller->getKey());
    }

    /** @return list<string> */
    public function paragraphs(): array
    {
        $paragraphs = [];

        foreach (preg_split("/\r\n\r\n|\n\n|\r\r/", trim((string) $this->content)) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $paragraphs[] = trim($paragraph);
            }
        }

        return $paragraphs;
    }
}
