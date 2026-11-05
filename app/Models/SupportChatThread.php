<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person's support chat on one surface of one company
 * (19_SUPPORT_CHAT_PLAN.md). A thread is only ever read through
 * SupportChatService, which filters on company + surface + owner_key.
 */
class SupportChatThread extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'surface', 'owner_key', 'contact_name', 'contact_phone',
        'status', 'asked_person_at', 'last_message_at',
    ];

    protected $casts = [
        'asked_person_at' => 'datetime',
        'last_message_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(SupportChatMessage::class, 'thread_id');
    }
}
