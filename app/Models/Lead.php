<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesSequentialNumber;
use App\Services\Crm\AttentionQueueService;
use App\Services\WebsiteWebhookDispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use BelongsToCompany, GeneratesSequentialNumber, SoftDeletes;

    public const SOURCES = [
        'facebook' => 'Facebook',
        'whatsapp' => 'WhatsApp',
        'website' => 'Website',
        'referral' => 'Referral',
        'walk_in' => 'Walk-in',
        'phone_call' => 'Phone Call',
        'email' => 'Email',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'quoted' => 'Quoted',
        'won' => 'Won',
        'lost' => 'Lost',
    ];

    public const TEMPERATURES = [
        'cold' => 'Cold',
        'warm' => 'Warm',
        'hot' => 'Hot',
    ];

    /** A follow-up date that has passed on a lead still being worked: a won or lost lead is never "overdue". */
    public function isFollowUpOverdue(): bool
    {
        return (bool) $this->next_follow_up_at?->isPast() && ! in_array($this->status, ['won', 'lost'], true);
    }

    protected $fillable = [
        'company_id', 'name', 'phone', 'email', 'source', 'external_reference', 'reference', 'status',
        'company_name', 'location', 'quantity_note', 'source_page', 'utm_source', 'utm_medium', 'utm_campaign',
        'submitted_by_customer_id', 'request_details',
        'interest', 'estimated_value', 'assigned_to', 'next_follow_up_at',
        'follow_up_reminded_at', 'opted_out_at', 'converted_customer_id', 'converted_order_id',
        'note', 'created_by',
        'qualification', 'temperature', 'qualification_score', 'qualification_summary',
        'temperature_locked',
        'contact_attempts', 'last_contacted_at', 'last_contacted_by',
    ];

    protected $casts = [
        'next_follow_up_at' => 'datetime',
        'follow_up_reminded_at' => 'datetime',
        'opted_out_at' => 'datetime',
        'estimated_value' => 'decimal:2',
        'qualification' => 'array',
        // Tasneem move, step 2a: the website form's extra answers, [{label, value}].
        'request_details' => 'array',
        'qualification_score' => 'integer',
        'temperature_locked' => 'boolean',
        'contact_attempts' => 'integer',
        'last_contacted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A request that came from a website gets the number its buyer sees ("Q-2026-000123").
        // BelongsToCompany's own creating hook has already set company_id by now.
        static::creating(function (Lead $lead): void {
            if ($lead->source === 'website' && blank($lead->reference)) {
                $lead->reference = static::nextReference($lead->company_id);
            }
        });

        // A lead removed for good takes its files with it (the database rows go by cascade, the files do not).
        static::forceDeleting(function (Lead $lead): void {
            $lead->attachments()->get()->each->delete();
        });

        static::updating(function (Lead $lead): void {
            // Moving the follow-up date means "remind me again" -- never let
            // a stale reminded_at from the old date suppress the new one.
            if ($lead->isDirty('next_follow_up_at') && ! $lead->isDirty('follow_up_reminded_at')) {
                $lead->follow_up_reminded_at = null;
            }
        });

        // One-way ERP -> website quote status tracking, same as
        // Order::booted()'s order.status_updated. Only leads the website
        // itself submitted (they carry its external_reference) are sent —
        // the website has no record of any other lead.
        static::updated(function (Lead $lead): void {
            if ($lead->wasChanged('status') && filled($lead->external_reference)) {
                app(WebsiteWebhookDispatcher::class)->dispatchLeadStatusUpdated($lead);
            }

            // A website lead waiting on the Needs attention list is answered
            // as soon as someone moves it past "new".
            if ($lead->wasChanged('status') && $lead->getOriginal('status') === 'new') {
                app(AttentionQueueService::class)->leadWorked($lead, auth()->user());
            }
        });
    }

    protected function sequentialNumberColumn(): string
    {
        return 'reference';
    }

    /**
     * The next "Q-<year>-<serial>" number of a company; the serial restarts every year (the same
     * format the Noor Solar website used, so numbers carry over). Trash counts: a lead in Trash
     * still holds its number.
     *
     * Only numbers whose serial is all digits are counted. The Noor Solar website made a number from
     * the time ("Q-2026-MIABC12X") when its counted one was taken, and the import keeps the numbers
     * buyers hold: read as the highest (it is the longest), such a number gave serial 0 + 1 again and
     * again, and every new request failed on the unique number (live, 2026-12-13).
     */
    public static function nextReference(?int $companyId = null): string
    {
        $prefix = 'Q-'.now()->format('Y').'-';
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';

        $highest = self::query()
            ->withoutGlobalScopes()
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->where('reference', 'like', $prefix.'%')
            ->pluck('reference')
            ->map(fn (string $reference): int => preg_match($pattern, $reference, $match) ? (int) $match[1] : 0)
            ->max();

        return $prefix.str_pad((string) (((int) $highest) + 1), 6, '0', STR_PAD_LEFT);
    }

    public function items(): HasMany
    {
        return $this->hasMany(LeadItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(LeadAttachment::class)->orderBy('id');
    }

    /** The signed-in website customer who sent the request, when there was one (the account's "my requests"). */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'submitted_by_customer_id')->withTrashed();
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Who last reached the buyer (a call, WhatsApp, e-mail or visit logged as "Reached"). */
    public function lastContactedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_contacted_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class);
    }

    /** The Needs attention item of a website request: when it opened, its due time and when staff first answered. */
    public function attentionItem(): HasOne
    {
        return $this->hasOne(AttentionItem::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function convertedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'converted_customer_id')->withTrashed();
    }

    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'converted_order_id');
    }

    public function isConverted(): bool
    {
        return $this->status === 'won' && $this->converted_customer_id !== null;
    }
}
