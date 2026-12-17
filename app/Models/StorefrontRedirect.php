<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An address redirect of the company's Next.js website (Tasneem move, step 2a): a visitor who opens `source` (a path
 * such as `/old-page`) is sent on to `destination` (a path on the same site or a full link), permanently (301/308) or
 * for now (302/307). Managed under Site → Website content → Redirects; the website's middleware reads the active ones
 * from `GET /api/v1/storefront/redirects`.
 */
class StorefrontRedirect extends Model
{
    use BelongsToCompany;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    protected $fillable = ['company_id', 'source', 'destination', 'is_permanent', 'reason', 'is_active'];

    protected $casts = [
        'is_permanent' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (StorefrontRedirect $redirect): void {
            $redirect->is_permanent ??= true;
            $redirect->is_active ??= true;
        });

        static::saving(function (StorefrontRedirect $redirect): void {
            $redirect->source = static::normalizeSource((string) $redirect->source);
            $redirect->destination = trim((string) $redirect->destination);
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    /**
     * The old address as a path: a full link to the site is cut down to its path, a leading slash is added, a trailing
     * one is dropped (except for "/"), and a query string or `#part` is kept out.
     */
    public static function normalizeSource(string $source): string
    {
        $source = trim($source);

        if (preg_match('#^https?://#i', $source) === 1) {
            $source = (string) (parse_url($source, PHP_URL_PATH) ?? '/');
        }

        $source = preg_replace('/[?#].*$/', '', $source) ?? $source;
        $source = '/'.ltrim($source, '/');

        return $source === '/' ? '/' : rtrim($source, '/');
    }

    /** A destination is a path on the same site ("/machines") or an http(s) link. */
    public static function isValidDestination(?string $destination): bool
    {
        $destination = trim((string) $destination);

        return $destination !== ''
            && (str_starts_with($destination, '/') && ! str_starts_with($destination, '//')
                || preg_match('#^https?://[^\s]+$#i', $destination) === 1);
    }
}
