<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\ListedOnWebsite;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A brand or company the website shows by its logo (Noor Solar move, step 5a). It is a name and a picture, so it has no
 * Bangla version.
 */
class StorefrontPartner extends Model
{
    use BelongsToCompany;
    use ListedOnWebsite;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'logo',
        'url',
        'sort_order',
        'is_active',
    ];
}
