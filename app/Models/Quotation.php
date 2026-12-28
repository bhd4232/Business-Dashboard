<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\GeneratesSequentialNumber;
use App\Services\Crm\SalesFollowUpService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quotation extends Model
{
    use BelongsToCompany, GeneratesSequentialNumber, SoftDeletes;

    public const STATUSES = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'accepted' => 'Accepted',
        'rejected' => 'Rejected',
        'expired' => 'Expired',
    ];

    /** Retail (খুচরা) or wholesale (পাইকারি) pricing (Noor Solar quotations, owner 2026-12-26). */
    public const PRICE_TYPES = [
        'retail' => 'Retail',
        'wholesale' => 'Wholesale',
    ];

    protected $fillable = [
        'company_id', 'lead_id', 'customer_id', 'quotation_number', 'status',
        'valid_until', 'discount_amount', 'total_amount', 'note', 'converted_order_id', 'created_by',
        'price_type', 'referred_by', 'customer_source', 'customer_name', 'customer_phone', 'customer_email', 'customer_company',
        'customer_address', 'required_by', 'payment_terms', 'delivery_terms', 'notes', 'sent_at',
    ];

    protected $casts = [
        'valid_until' => 'date',
        'sent_at' => 'datetime',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (Quotation $quotation): void {
            $quotation->quotation_number ??= static::nextQuotationNumber();
            $quotation->status ??= 'draft';
            $quotation->price_type ??= 'retail';
        });
        // When it was first sent (app and web alike).
        static::saving(function (Quotation $quotation): void {
            if ($quotation->status === 'sent' && $quotation->sent_at === null) {
                $quotation->sent_at = now();
            }
        });
        static::updated(function (Quotation $quotation): void {
            if ($quotation->wasChanged('status') && $quotation->status === 'sent' && $quotation->lead_id) {
                $conversation = Conversation::query()->where('company_id', $quotation->company_id)->where('lead_id', $quotation->lead_id)->latest('last_message_at')->first();
                if ($conversation) {
                    app(SalesFollowUpService::class)->schedule($conversation, quotation: $quotation);
                }
            }
        });
    }

    protected function sequentialNumberColumn(): string
    {
        return 'quotation_number';
    }

    public static function nextQuotationNumber(): string
    {
        $base = 'QT-'.now()->format('Ymd').'-';
        $lastNumber = self::query()
            ->withoutGlobalScopes()
            ->where('quotation_number', 'like', $base.'%')
            // Length-first keeps the sort numerically correct once the daily
            // sequence passes 9999 ("...-10000" would otherwise rank below
            // "...-9999" under a plain string ORDER BY).
            ->orderByRaw('LENGTH(quotation_number) desc')
            ->orderByDesc('quotation_number')
            ->value('quotation_number');

        $sequence = $lastNumber ? ((int) substr($lastNumber, -4)) + 1 : 1;

        return $base.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /** A quotation keeps showing the lead it was made for while that lead is in Trash (plan T4b); converting it still needs the lead restored. */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'converted_order_id');
    }

    public function recalculateTotal(): void
    {
        $itemsTotal = (float) $this->items()->sum('subtotal');
        $total = $itemsTotal - (float) $this->discount_amount;

        if ((float) $this->total_amount !== $total) {
            $this->forceFill(['total_amount' => $total])->saveQuietly();
        }
    }

    /** The name printed on the paper: the snapshot, else the customer's or the lead's name. */
    public function recipientName(): ?string
    {
        return filled($this->customer_name) ? $this->customer_name : ($this->customer?->name ?? $this->lead?->name);
    }

    public function recipientPhone(): ?string
    {
        return filled($this->customer_phone) ? $this->customer_phone : ($this->customer?->phone ?? $this->lead?->phone);
    }

    public function isExpired(): bool
    {
        return $this->valid_until && $this->valid_until->isPast() && $this->status === 'sent';
    }
}
