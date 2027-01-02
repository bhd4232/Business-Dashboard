<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A label staff put on a customer (identified by ChatLabelService::contactKey()). */
class ChatLabelContact extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'chat_label_id', 'contact_key', 'created_by'];

    public function label(): BelongsTo
    {
        return $this->belongsTo(ChatLabel::class, 'chat_label_id');
    }
}
