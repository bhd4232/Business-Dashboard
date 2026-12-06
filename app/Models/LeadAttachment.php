<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\CompanyStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * A file a buyer sent with a website quotation request (a BOQ, a datasheet, a photo). The bytes are on
 * the company's private storage (never a public URL); staff of the same company who may use CRM
 * download it through `LeadAttachmentDownloadController`.
 */
class LeadAttachment extends Model
{
    use BelongsToCompany;

    /** The most one file may be, in bytes (the same limit the website's own form had). */
    public const MAX_BYTES = 10 * 1024 * 1024;

    protected $fillable = ['company_id', 'lead_id', 'filename', 'mime', 'size', 'path'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    protected static function booted(): void
    {
        // Deleting the row (a lead removed for good) takes its file with it.
        static::deleted(function (LeadAttachment $attachment): void {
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
                // A path that is not this company's own is never touched.
            }
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }
}
