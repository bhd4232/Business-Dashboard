<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\RefreshesProductOnWebsite;
use App\Services\CompanyStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * A file a visitor can download from a product page: the datasheet, the manual, the warranty card, a certificate, a test report or a packing sheet. The file is on
 * the company's public disk like a product image, because a visitor must be able to open it without signing in.
 * The link text (`title`) has a Bangla version in `translations` (HasTranslations); left empty, the website shows
 * the kind's own name.
 */
class ProductDocument extends Model
{
    use BelongsToCompany, HasTranslations, RefreshesProductOnWebsite;

    public const KIND_DATASHEET = 'datasheet';

    public const KIND_MANUAL = 'manual';

    public const KIND_WARRANTY = 'warranty';

    public const KIND_CERTIFICATE = 'certificate';

    public const KIND_TEST_REPORT = 'test_report';

    public const KIND_PACKING_SHEET = 'packing_sheet';

    public const KIND_OTHER = 'other';

    public const KINDS = [
        self::KIND_DATASHEET => 'Datasheet',
        self::KIND_MANUAL => 'Manual',
        self::KIND_WARRANTY => 'Warranty',
        self::KIND_CERTIFICATE => 'Certificate',
        self::KIND_TEST_REPORT => 'Test report',
        self::KIND_PACKING_SHEET => 'Packing sheet',
        self::KIND_OTHER => 'Other',
    ];

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['title'];

    protected $fillable = ['company_id', 'product_id', 'kind', 'title', 'translations', 'path', 'sort_order'];

    protected function casts(): array
    {
        return [
            'translations' => 'json:unicode',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // A row removed from the product takes its file with it (a path that is not this company's own is never touched).
        static::deleted(function (ProductDocument $document): void {
            $company = Company::query()->find($document->company_id);

            if (! $company || blank($document->path)) {
                return;
            }

            try {
                $location = app(CompanyStorageService::class)->locatePublic($document->path, $company);

                if ($location !== null) {
                    Storage::disk($location['disk'])->delete($location['path']);
                }
            } catch (InvalidArgumentException) {
                // Nothing to delete.
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** What the link says: the admin's title in the visitor's language, else the kind's name in that language. */
    public function displayTitle(?string $locale = null): string
    {
        $title = $this->translated('title', $locale);

        return filled($title) ? $title : __(self::KINDS[$this->kind] ?? 'Other');
    }
}
