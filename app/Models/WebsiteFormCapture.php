<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A website form that was started and not sent (Noor Solar move): the phone or e-mail a visitor typed, and where. It
 * is "still typing" for a quarter of an hour, then "needs follow-up" (staff are alerted unless the person is already a
 * lead or a customer), and staff turn it into a lead, mark it contacted, dismiss it or call it spam.
 */
class WebsiteFormCapture extends Model
{
    use BelongsToCompany;

    public const STATUS_CAPTURED = 'captured';

    public const STATUS_ABANDONED = 'abandoned';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUS_SPAM = 'spam';

    public const STATUSES = [
        self::STATUS_CAPTURED => 'Still typing',
        self::STATUS_ABANDONED => 'Needs follow-up',
        self::STATUS_CONTACTED => 'Contacted',
        self::STATUS_CONVERTED => 'Became a lead',
        self::STATUS_DISMISSED => 'Dismissed',
        self::STATUS_SPAM => 'Spam',
    ];

    /** The statuses that still wait for someone (a row staff handled, or that was sent, is never reopened). */
    public const OPEN_STATUSES = [self::STATUS_CAPTURED, self::STATUS_ABANDONED];

    /** The forms of the website that send what the visitor typed. */
    public const FORMS = [
        'quote' => 'Quote form',
        'contact' => 'Contact form',
        'closing-cta' => 'Home page form',
        'advisor' => 'Solar advisor',
        'affiliate' => 'Affiliate application',
        'register' => 'Registration',
        'footer' => 'Footer e-mail',
    ];

    protected $fillable = [
        'company_id', 'capture_key', 'form_id', 'phone', 'email', 'name', 'location', 'product_id', 'product_name',
        'page_path', 'locale', 'utm_source', 'utm_medium', 'utm_campaign', 'ip_hash', 'user_agent', 'status',
        'known_customer', 'lead_id', 'notified_at', 'contacted_by', 'note',
    ];

    protected $casts = [
        'known_customer' => 'boolean',
        'notified_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function formLabel(): string
    {
        return __(self::FORMS[$this->form_id] ?? $this->form_id);
    }
}
