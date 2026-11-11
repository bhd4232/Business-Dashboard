<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A media file the paired extension uploaded itself when the marketplace
 * CDN refused the ERP server. It stays private until the capture is
 * imported, then ImportSupplierMediaJob copies it into product media.
 */
class SupplierImportMedia extends Model
{
    use BelongsToCompany;

    public const KIND_IMAGE = 'image';

    public const KIND_VIDEO = 'video';

    protected $fillable = [
        'company_id',
        'supplier_import_token_id',
        'supplier_import_id',
        'kind',
        'path',
        'original_url',
        'original_name',
        'mime_type',
        'size',
        'sort_order',
    ];

    protected $casts = [
        'size' => 'integer',
        'sort_order' => 'integer',
    ];

    public function token(): BelongsTo
    {
        return $this->belongsTo(SupplierImportToken::class, 'supplier_import_token_id');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(SupplierImport::class, 'supplier_import_id');
    }

    public function isImage(): bool
    {
        return $this->kind === self::KIND_IMAGE;
    }
}
