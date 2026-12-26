<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of a purchase's import journey, kept for the timeline and audit. */
class PurchaseStatusTransition extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'purchase_id',
        'changed_by',
        'from_status',
        'to_status',
        'happened_on',
        'source',
        'note',
    ];

    protected $casts = [
        'happened_on' => 'date',
    ];

    /**
     * When the step happened: the day picked in the pop-up, with the entry's own time when that day is the day it was
     * entered. A back-dated step has no time of day (midnight).
     */
    public function happenedAt(): ?CarbonInterface
    {
        if ($this->happened_on === null || $this->happened_on->isSameDay($this->created_at)) {
            return $this->created_at;
        }

        return $this->happened_on;
    }

    public function isBackDated(): bool
    {
        return $this->happened_on !== null && ! $this->happened_on->isSameDay($this->created_at);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
