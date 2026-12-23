<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One visitor who opened a leader's referral link on one day. The address is kept only as a keyed hash. */
class ResellerReferralVisit extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'leader_id',
        'ip_hash',
        'browser',
        'visited_on',
    ];

    protected function casts(): array
    {
        return [
            'visited_on' => 'date',
        ];
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'leader_id')->withTrashed();
    }
}
