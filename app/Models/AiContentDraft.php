<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One AI-written text a person can edit and approve before using it. Nothing here is published by itself. */
class AiContentDraft extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    public const TYPE_CAPTION = 'caption';

    public const TYPE_PRODUCT_DESCRIPTION = 'product_description';

    public const TYPE_AD_COPY = 'ad_copy';

    public const TYPE_SMS = 'sms';

    /** @var array<string, string> */
    public const TYPES = [
        self::TYPE_CAPTION => 'Social media post',
        self::TYPE_PRODUCT_DESCRIPTION => 'Product description',
        self::TYPE_AD_COPY => 'Ad text',
        self::TYPE_SMS => 'SMS offer',
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    /** @var array<string, string> */
    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_APPROVED => 'Approved',
    ];

    protected $guarded = ['id'];

    protected $casts = ['approved_at' => 'datetime'];

    protected $attributes = ['status' => self::STATUS_DRAFT];

    protected static function booted(): void
    {
        // A changed text has not been checked yet.
        static::updating(function (self $draft): void {
            if ($draft->isDirty(['headline', 'content']) && ! $draft->isDirty('status')) {
                $draft->status = self::STATUS_DRAFT;
                $draft->approved_by = null;
                $draft->approved_at = null;
            }
        });
    }

    public function approve(User $user): void
    {
        $this->forceFill([
            'status' => self::STATUS_APPROVED,
            'approved_by' => $user->getKey(),
            'approved_at' => now(),
        ])->save();
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function generatedImage(): BelongsTo
    {
        return $this->belongsTo(GeneratedImage::class);
    }
}
