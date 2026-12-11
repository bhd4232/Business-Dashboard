<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ListedOnWebsite;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A customer's words about the company, shown on the website (Noor Solar move, step 5a). Not a product review: it is
 * written or approved by the owner and is not tied to a product.
 */
class StorefrontTestimonial extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use ListedOnWebsite;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['quote', 'author_name', 'author_role', 'author_company'];

    protected $fillable = [
        'company_id',
        'quote',
        'author_name',
        'author_role',
        'author_company',
        'photo',
        'rating',
        'source',
        'translations',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'translations' => 'json:unicode',
        'rating' => 'integer',
    ];

    /**
     * Who wrote it (Tasneem move, step 2a): staff, or a visitor through the website's review form
     * (`POST /api/v1/storefront/testimonials`). A visitor's one starts switched off; turning it on is the approval.
     */
    public const SOURCE_STAFF = 'staff';

    public const SOURCE_VISITOR = 'visitor';

    public const SOURCES = [
        self::SOURCE_STAFF => 'Staff',
        self::SOURCE_VISITOR => 'Website visitor',
    ];

    protected static function booted(): void
    {
        static::creating(function (StorefrontTestimonial $testimonial): void {
            $testimonial->source ??= self::SOURCE_STAFF;
        });
    }
}
