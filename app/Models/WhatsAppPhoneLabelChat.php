<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** A customer chat that carries a phone label now. A mirror only, see WhatsAppPhoneLabel. */
class WhatsAppPhoneLabelChat extends Model
{
    use BelongsToCompany;

    protected $table = 'whatsapp_phone_label_chats';

    protected $fillable = ['company_id', 'channel_id', 'wa_label_id', 'chat_jid', 'contact_key'];
}
