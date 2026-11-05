<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportChatMessage extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'thread_id', 'surface', 'role', 'body', 'source', 'meta'];

    protected $casts = ['meta' => 'array'];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(SupportChatThread::class, 'thread_id');
    }
}
