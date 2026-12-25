<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An unfinished website form (Noor Solar move, step 1b): what a visitor typed into a form of the Next.js site (phone or
 * e-mail, perhaps a name, the product and the page) before sending it. The website sends it with
 * `POST /api/v1/storefront/form-captures`; `FormLeadService` keeps the rules (upsert, convert, abandon, purge).
 *
 * Lifecycle: `captured` while the visitor may still be typing → `abandoned` after 15 minutes without a send (staff are
 * told) → `contacted` / `dismissed` / `spam` by staff, or `converted` when the visitor sent the form after all or staff
 * turned the row into a lead.
 */
class FormLead extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    public const STATUS_CAPTURED = 'captured';

    public const STATUS_ABANDONED = 'abandoned';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUS_SPAM = 'spam';

    public const STATUSES = [
        self::STATUS_CAPTURED => 'Still typing',
        self::STATUS_ABANDONED => 'Not sent',
        self::STATUS_CONTACTED => 'Contacted',
        self::STATUS_CONVERTED => 'Converted',
        self::STATUS_DISMISSED => 'Dismissed',
        self::STATUS_SPAM => 'Spam',
    ];

    /** The statuses staff may set by hand ("Set status"). */
    public const STAFF_STATUSES = [
        self::STATUS_ABANDONED,
        self::STATUS_CONTACTED,
        self::STATUS_DISMISSED,
        self::STATUS_SPAM,
    ];

    /** Still worth a call: not sent, or contacted and not settled yet (the website's "Open" list). */
    public const OPEN_STATUSES = [self::STATUS_ABANDONED, self::STATUS_CONTACTED];

    /** The forms of the website, with the names staff see (the website's FORM_LABELS). */
    public const FORMS = [
        'quote' => 'Quote form',
        'contact' => 'Contact form',
        'closing-cta' => 'Home page form',
        'advisor' => 'Solar advisor',
        'affiliate' => 'Affiliate application',
        'register' => 'Registration',
        'footer' => 'Footer email',
    ];

    protected $fillable = [
        'company_id', 'capture_key', 'form_id', 'phone', 'email', 'name', 'location', 'product_id', 'product_name',
        'page_path', 'locale', 'utm_source', 'utm_medium', 'utm_campaign', 'ip_hash', 'user_agent', 'status',
        'known_customer', 'lead_id', 'customer_id', 'notified_at', 'contacted_by', 'contacted_at', 'note',
    ];

    protected $casts = [
        'known_customer' => 'boolean',
        'notified_at' => 'datetime',
        'contacted_at' => 'datetime',
    ];

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn($this->qualifyColumn('status'), self::OPEN_STATUSES);
    }

    /** What staff list: everything except rows whose visitor may still be typing. */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), '!=', self::STATUS_CAPTURED);
    }

    public function formLabel(): string
    {
        return __(self::FORMS[$this->form_id] ?? (string) $this->form_id);
    }

    /** The name staff call the row by: the visitor's name, else the phone, else the e-mail. */
    public function displayName(): string
    {
        return (string) ($this->name ?: $this->phone ?: $this->email ?: __('Website visitor'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function contactedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contacted_by');
    }
}
