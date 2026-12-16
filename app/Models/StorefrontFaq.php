<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ListedOnWebsite;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A question and its answer for the website's FAQ (Noor Solar move, step 5a). Not the support chat's `CompanyFaq`,
 * which answers a chat message by keyword and is never shown on a page.
 */
class StorefrontFaq extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use ListedOnWebsite;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['question', 'answer'];

    protected $fillable = [
        'company_id',
        'question',
        'answer',
        'translations',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'translations' => 'json:unicode',
    ];
}
