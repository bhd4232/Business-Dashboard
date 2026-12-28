<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reseller asking to become a team leader: what they had delivered, the rules they accepted (text and version, as
 * they read them) and what staff decided. Kept as history; a turned-down one can be followed by a new one later.
 */
class ResellerTeamApplication extends Model
{
    use BelongsToCompany;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Run through __() where displayed. */
    public const STATUSES = [
        self::STATUS_PENDING => 'Pending review',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_REJECTED => 'Rejected',
    ];

    protected $fillable = [
        'company_id',
        'customer_id',
        'delivered_orders',
        'rules_version',
        'rules_text',
        'ip_hash',
        'status',
        'reason',
        'decided_by',
        'decided_at',
    ];

    protected $hidden = [
        'ip_hash',
    ];

    protected function casts(): array
    {
        return [
            'delivered_orders' => 'integer',
            'rules_version' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
