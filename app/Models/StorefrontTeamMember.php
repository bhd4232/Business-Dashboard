<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\ListedOnWebsite;
use App\Models\Concerns\NotifiesWebsiteOfStorefrontChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person of the management team the website shows (Tasneem move, step 2a; the Tasneem Knit website kept them in its
 * code): name, role, a short bio, a photo and a link to their own profile page. The name may stay empty until it is
 * confirmed; the website then shows the role only. Served by `GET /api/v1/storefront/team`.
 */
class StorefrontTeamMember extends Model
{
    use BelongsToCompany;
    use HasTranslations;
    use ListedOnWebsite;
    use NotifiesWebsiteOfStorefrontChanges;
    use SoftDeletes;

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['name', 'role', 'bio'];

    protected $fillable = [
        'company_id',
        'name',
        'role',
        'bio',
        'photo',
        'profile_url',
        'translations',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'translations' => 'json:unicode',
    ];
}
