<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\CompanyStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * A paper of an import's journey (owner 2026-12-10): the bank's LC copy, the TT / swift copy,
 * or the documents the factory sends after the LC (uploaded, or saved from an e-mail).
 * Stored in company-scoped private storage via CompanyStorageService, the same way as
 * LcFileAttachment, and served only to staff who may view the purchase.
 */
class PurchaseAttachment extends Model
{
    use BelongsToCompany;

    /** Same limit as an LC scan (10 MB). */
    public const MAX_BYTES = LcFileAttachment::MAX_BYTES;

    public const KIND_LC_COPY = 'lc_copy';

    public const KIND_TT_COPY = 'tt_copy';

    public const KIND_FACTORY_DOCUMENTS = 'factory_documents';

    public const KIND_OTHER = 'other';

    public const KINDS = [
        self::KIND_LC_COPY => 'LC copy from the bank',
        self::KIND_TT_COPY => 'TT / swift copy',
        self::KIND_FACTORY_DOCUMENTS => 'Factory documents',
        self::KIND_OTHER => 'Other paper',
    ];

    protected $fillable = [
        'company_id',
        'purchase_id',
        'uploaded_by',
        'kind',
        'label',
        'filename',
        'mime',
        'size',
        'path',
        'email_attachment_id',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (PurchaseAttachment $attachment): void {
            $company = Company::query()->find($attachment->company_id);

            if (! $company || blank($attachment->path)) {
                return;
            }

            try {
                $location = app(CompanyStorageService::class)->locatePrivate($attachment->path, $company);

                if ($location !== null) {
                    Storage::disk($location['disk'])->delete($location['path']);
                }
            } catch (InvalidArgumentException) {
                // Never touch a path outside this company's private storage.
            }
        });
    }

    public static function kindLabel(?string $kind): string
    {
        return __(self::KINDS[$kind] ?? self::KINDS[self::KIND_OTHER]);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
