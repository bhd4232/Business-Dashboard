<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\RefreshesProductOnWebsite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a product's specification table ("Rated power" / "550 W"). The base text is what the admin typed
 * (English by convention); the Bangla version of the label and of the value is in `translations`
 * (HasTranslations), so the website shows the row in the visitor's language.
 */
class ProductSpec extends Model
{
    use BelongsToCompany, HasTranslations, RefreshesProductOnWebsite;

    /** Text with a Bangla version (HasTranslations). */
    protected array $translatable = ['label', 'value'];

    protected $fillable = ['company_id', 'product_id', 'label', 'value', 'translations', 'sort_order'];

    protected function casts(): array
    {
        return [
            'translations' => 'json:unicode',
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
