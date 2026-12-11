<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A request sent through the website's guest-post / backlink portal (Tasneem move, step 2a; the Tasneem Knit website's
 * `/guest-post` page): a backlink exchange, a guest post, a page or an ad, with the sender's website and its domain
 * rating. Staff work it under Site → Website content → Guest-post requests (status and their own notes); the website
 * sends it with `POST /api/v1/storefront/portal/requests`.
 */
class StorefrontPortalRequest extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    public const SERVICE_BACKLINK_EXCHANGE = 'backlink_exchange';

    public const SERVICE_GUEST_POST = 'guest_post';

    public const SERVICE_PAGE = 'page';

    public const SERVICE_AD = 'ad';

    public const SERVICES = [
        self::SERVICE_BACKLINK_EXCHANGE => 'Backlink exchange',
        self::SERVICE_GUEST_POST => 'Guest post',
        self::SERVICE_PAGE => 'Page',
        self::SERVICE_AD => 'Advertisement',
    ];

    public const STATUS_NEW = 'new';

    public const STATUS_REVIEWING = 'reviewing';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_NEW => 'New',
        self::STATUS_REVIEWING => 'Reviewing',
        self::STATUS_ACCEPTED => 'Accepted',
        self::STATUS_REJECTED => 'Rejected',
    ];

    protected $fillable = [
        'company_id', 'service', 'name', 'email', 'phone', 'site_url', 'site_dr', 'niche', 'target_url', 'anchor_text',
        'message', 'status', 'admin_notes', 'ip_hash',
    ];

    protected $casts = [
        'site_dr' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (StorefrontPortalRequest $request): void {
            $request->status ??= self::STATUS_NEW;
        });
    }
}
