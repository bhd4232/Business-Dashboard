<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An e-mail address that subscribed to the website's blog (Noor Solar move, step 1b). One per address and company; the
 * address is kept in lower case. Listed and exported as CSV under Site → Website content → Blog subscribers. No mail is
 * sent to it yet. The Next.js site subscribes through the API (StorefrontBlogEngagementController::subscribe), the
 * Market Hub storefront through its subscribe band (Storefront\SubscribeController); both call subscribe().
 */
class StorefrontBlogSubscriber extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = ['company_id', 'email', 'locale'];

    /**
     * Adds the address to the current company's list (lower case). An address staff removed earlier is brought back.
     *
     * @return bool true when the address was already on the list
     */
    public static function subscribe(string $email, string $locale = 'en'): bool
    {
        $email = mb_strtolower(trim($email));
        $locale = in_array($locale, ['en', 'bn'], true) ? $locale : 'en';

        $existing = static::query()->withTrashed()->where('email', $email)->first();

        if ($existing && ! $existing->trashed()) {
            return true;
        }

        if ($existing) {
            // Staff removed the address earlier; the visitor asks again, so it is back.
            $existing->restore();
            $existing->update(['locale' => $locale]);

            return false;
        }

        try {
            static::query()->create(['email' => $email, 'locale' => $locale]);
        } catch (UniqueConstraintViolationException) {
            return true;
        }

        return false;
    }
}
