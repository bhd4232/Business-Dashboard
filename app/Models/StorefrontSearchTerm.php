<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One word visitors typed into the storefront search, with how often (owner decision 2026-12-20, design item 6:
 * "Trending search"). The Market Hub home shows the most searched words as chips; staff can hide one
 * (Site → Trending searches). A counter row, never deleted.
 */
class StorefrontSearchTerm extends Model
{
    use BelongsToCompany;

    /** How many chips the home page shows at most. */
    public const SHOWN = 16;

    /** A word searched only before this many days stops trending. */
    public const FRESH_DAYS = 90;

    protected $fillable = ['company_id', 'term', 'searches', 'last_searched_at', 'is_hidden'];

    protected $casts = [
        'searches' => 'integer',
        'last_searched_at' => 'datetime',
        'is_hidden' => 'boolean',
    ];

    /** The stored form of a search: trimmed, single spaces, lower case, at most 80 characters; null when too short. */
    public static function normalize(?string $search): ?string
    {
        $term = Str::of((string) $search)->squish()->lower()->limit(80, '')->trim()->value();

        return mb_strlen($term) >= 2 ? $term : null;
    }

    /** Count one search for the company. Never throws: a failed count must not break the catalog page. */
    public static function record(int $companyId, ?string $search): void
    {
        $term = self::normalize($search);

        if ($term === null) {
            return;
        }

        try {
            $row = static::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $companyId, 'term' => $term],
                ['searches' => 0],
            );
            static::withoutGlobalScopes()->whereKey($row->getKey())->increment('searches', 1, ['last_searched_at' => now()]);
        } catch (QueryException $exception) {
            report($exception);
        }
    }

    public function scopeTrending(Builder $query): Builder
    {
        return $query
            ->where('is_hidden', false)
            ->where('searches', '>', 0)
            ->where('last_searched_at', '>=', now()->subDays(self::FRESH_DAYS))
            ->orderByDesc('searches')
            ->orderByDesc('last_searched_at');
    }

    /** @return Collection<int, string> the company's trending words, most searched first */
    public static function trendingFor(int $companyId, int $limit = self::SHOWN): Collection
    {
        return static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->trending()
            ->limit($limit)
            ->pluck('term');
    }
}
