<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ListedOnWebsite;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Model;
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
        'translations',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'translations' => 'json:unicode',
    ];

    protected static function booted(): void
    {
        static::saving(function (StorefrontProject $project): void {
            $project->slug = static::normalizeSlug($project->slug ?: $project->title);
        });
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
