<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One product page captured by the paired Alibaba/1688 browser extension, waiting for review. */
class SupplierImport extends Model
{
    use BelongsToCompany;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_DISCARDED = 'discarded';

    public const SOURCES = [
        'alibaba' => 'Alibaba',
        '1688' => '1688',
        'amazon' => 'Amazon',
    ];

    protected $fillable = [
        'company_id',
        'user_id',
        'supplier_import_token_id',
        'source',
        'source_url',
        'title',
        'payload',
        'status',
        'purchase_id',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    public function token(): BelongsTo
    {
        return $this->belongsTo(SupplierImportToken::class, 'supplier_import_token_id');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function itemCount(): int
    {
        return count($this->payload['items'] ?? []);
    }
}
