<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One WhatsApp Business label as a QR-linked phone has it. A mirror only: the ERP never changes the phone. */
class WhatsAppPhoneLabel extends Model
{
    use BelongsToCompany;

    protected $table = 'whatsapp_phone_labels';

    protected $fillable = ['company_id', 'channel_id', 'wa_label_id', 'name', 'color', 'deleted_on_phone', 'chat_label_id'];

    protected $casts = ['deleted_on_phone' => 'boolean', 'color' => 'integer'];

    public function chatLabel(): BelongsTo
    {
        return $this->belongsTo(ChatLabel::class)->withTrashed();
    }
}
