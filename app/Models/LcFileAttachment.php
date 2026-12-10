<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\CompanyStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * An uploaded scan or paper attached to an LC file (PDF, JPG, PNG).
 * Stored in company-scoped private storage via CompanyStorageService
 * and served only to staff with trade.lc on that company.
 */
class LcFileAttachment extends Model
{
    use BelongsToCompany;

    /** Maximum upload size per LC paper/scan (10 MB). */
    public const MAX_BYTES = 10 * 1024 * 1024;

    protected $fillable = [
        'company_id',
        'lc_file_id',
        'uploaded_by',
        'label',
        'filename',
        'mime',
        'size',
        'path',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (LcFileAttachment $attachment): void {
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

    public function lcFile(): BelongsTo
    {
        return $this->belongsTo(LcFile::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
