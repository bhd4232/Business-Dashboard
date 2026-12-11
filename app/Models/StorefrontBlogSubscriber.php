<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An e-mail address that subscribed to the website's blog (Noor Solar move, step 1b). One per address and company; the
 * address is kept in lower case. Listed and exported as CSV under Site → Website content → Blog subscribers. No mail is
 * sent to it yet.
 */
class StorefrontBlogSubscriber extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = ['company_id', 'email', 'locale'];
}
