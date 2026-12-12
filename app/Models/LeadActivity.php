<?php

namespace App\Models;

use App\Models\Concerns\RelationsFollowTheirRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeadActivity extends Model
{
    use RelationsFollowTheirRecord;
    use SoftDeletes;

    public const TYPES = [
        'call' => 'Call',
        'message' => 'Message',
        'note' => 'Note',
        'meeting' => 'Meeting',
        'status_change' => 'Status Change',
        'whatsapp' => 'WhatsApp',
        'email' => 'Email',
        'visit' => 'Visit',
        'follow_up' => 'Follow-up',
    ];

    /** The ways staff reach a buyer, logged with an outcome (LeadOutreachService). */
    public const CHANNELS = ['call', 'whatsapp', 'email', 'visit'];

    public const OUTCOME_REACHED = 'reached';

    public const OUTCOME_NO_ANSWER = 'no_answer';

    public const OUTCOMES = [
        self::OUTCOME_REACHED => 'Reached',
        self::OUTCOME_NO_ANSWER => 'No answer',
    ];

    protected $fillable = ['lead_id', 'user_id', 'type', 'outcome', 'note', 'next_action_at'];

    protected $casts = ['next_action_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
