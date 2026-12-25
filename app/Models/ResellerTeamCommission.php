<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Lang;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A team leader's share of one member's order. The member paid company_amount + amount for the products; the amount is
 * the leader's, payable once the order is delivered (the same rule as the member's own profit). Written only by
 * ResellerTeamService. Once payable the amount no longer changes; only a return or a cancellation takes it back.
 */
class ResellerTeamCommission extends Model
{
    use BelongsToCompany;

    public const DECISION_RELEASED = 'released';

    public const DECISION_FORFEITED = 'forfeited';

    public const STATE_HELD = 'held';

    public const STATE_FORFEITED = 'forfeited';

    /** Run through __() where displayed. */
    public const STATES = [
        ResellerCommission::STATUS_PENDING => 'Pending delivery',
        ResellerCommission::STATUS_PAYABLE => 'Payable',
        self::STATE_HELD => 'On hold',
        self::STATE_FORFEITED => 'Not paid (staff decision)',
        ResellerCommission::STATUS_CANCELLED => 'Cancelled',
    ];

    protected $fillable = [
        'company_id',
        'order_id',
        'leader_id',
        'member_id',
        'company_amount',
        'amount',
        'held_amount',
        'forfeited_amount',
        'hold_decision',
        'status',
        'payable_at',
    ];

    protected function casts(): array
    {
        return [
            'company_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'held_amount' => 'decimal:2',
            'forfeited_amount' => 'decimal:2',
            'payable_at' => 'datetime',
        ];
    }

    /** What of the amount is really the leader's now: not on hold and not given up. */
    public function net(): float
    {
        return $this->status === ResellerCommission::STATUS_CANCELLED
            ? 0.0
            : round((float) $this->amount - (float) $this->held_amount - (float) $this->forfeited_amount, 2);
    }

    /** The one word for this row: the order's state, unless it is on hold or was given up. */
    public function state(): string
    {
        return match (true) {
            $this->status === ResellerCommission::STATUS_CANCELLED => ResellerCommission::STATUS_CANCELLED,
            (float) $this->held_amount > 0 => self::STATE_HELD,
            (float) $this->forfeited_amount > 0 => self::STATE_FORFEITED,
            default => (string) $this->status,
        };
    }

    /** state() in the language of the screen. */
    public function stateLabel(): string
    {
        return Lang::map(self::STATES)[$this->state()] ?? $this->state();
    }

    public static function stateColor(string $state): string
    {
        return match ($state) {
            ResellerCommission::STATUS_PAYABLE => 'success',
            ResellerCommission::STATUS_PENDING => 'warning',
            self::STATE_HELD => 'info',
            default => 'danger',
        };
    }

    /** Rows whose state() is the given one; everything when none is given. */
    public function scopeInState(Builder $query, ?string $state): Builder
    {
        return match ($state) {
            ResellerCommission::STATUS_CANCELLED => $query->where('status', ResellerCommission::STATUS_CANCELLED),
            self::STATE_HELD => $query->onHold(),
            self::STATE_FORFEITED => $query->where('status', '!=', ResellerCommission::STATUS_CANCELLED)->where('held_amount', '<=', 0)->where('forfeited_amount', '>', 0),
            ResellerCommission::STATUS_PENDING, ResellerCommission::STATUS_PAYABLE => $query->where('status', $state)->where('held_amount', '<=', 0)->where('forfeited_amount', '<=', 0),
            default => $query,
        };
    }

    /** Rows on hold that staff still have to decide about. */
    public function scopeOnHold(Builder $query): Builder
    {
        return $query->where('held_amount', '>', 0)->where('status', '!=', ResellerCommission::STATUS_CANCELLED);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'leader_id')->withTrashed();
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'member_id')->withTrashed();
    }
}
