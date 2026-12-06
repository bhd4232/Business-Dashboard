<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ListedOnWebsite;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One figure the website shows with a caption, for example "250" "MW supplied" (Noor Solar move, step 5a). The owner
 * types the number; it is not computed from the ERP, so the website never shows a figure the owner did not approve.
 */
class StorefrontStat extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use ListedOnWebsite;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    /** Text with a Bangla version (HasTranslations). The prefix and the suffix are symbols and are not translated. */
    protected array $translatable = ['label', 'description'];

    protected $fillable = [
        'company_id',
        'label',
        'value',
        'prefix',
        'suffix',
        'description',
        'translations',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'translations' => 'json:unicode',
    ];
}
