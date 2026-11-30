<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product line a buyer listed on a website quotation request (a Lead). It is what they asked
 * for, in their own words ("50 pcs", "1 container"), not a priced line: staff price the request
 * in a Quotation.
 */
class LeadItem extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'lead_id', 'product_id', 'name', 'model', 'quantity', 'unit_note', 'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
