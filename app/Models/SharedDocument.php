<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\CompanyStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A PDF shared by a link that never changes: anyone with the link can read it,
 * without signing in, while the link is on and the document is not in Trash.
 * A new file on the same document is shown at the same link.
 */
class SharedDocument extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    /** The token is not fillable: it is made once and is the link. */
    protected $fillable = ['company_id', 'title', 'file_path', 'original_name', 'is_active', 'uploaded_by'];

    protected $casts = ['is_active' => 'boolean'];

    protected $attributes = ['is_active' => true];

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            $document->token = Str::random(32);
        });

        // Deleted permanently: the file goes too.
        static::forceDeleted(function (self $document): void {
            $location = $document->company
                ? app(CompanyStorageService::class)->locatePrivate($document->file_path, $document->company)
                : null;

            if ($location !== null) {
                rescue(fn () => Storage::disk($location['disk'])->delete($location['path']));
            }
        });
    }

    /** The link to send. Always on the ERP's own address, whichever domain the staff member is on. */
    public function shareUrl(): string
    {
        return rtrim((string) config('app.url'), '/').route('shared-documents.show', ['token' => $this->token], false);
    }

    /** The name a reader's browser gives the file. */
    public function downloadName(): string
    {
        $name = trim(str_replace(['/', '\\', '%'], '-', (string) $this->title)) ?: 'document';

        return Str::limit($name, 120, '').'.pdf';
    }
}
