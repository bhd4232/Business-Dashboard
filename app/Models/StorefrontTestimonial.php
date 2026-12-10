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
        'translations',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'translations' => 'json:unicode',
    ];
}
