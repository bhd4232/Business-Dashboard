<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Owner (2026-11-25): the hand-typed profit share report of one project. Purchase
 * lines, selling amount and local BD expense lines are typed in; everything else
 * is worked out by `ProfitShareReportService`, never stored.
 */
class ProjectProfitReport extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'project_id', 'machine_name', 'purchase_items', 'selling_amount', 'local_items'];

    protected $casts = ['purchase_items' => 'array', 'local_items' => 'array', 'selling_amount' => 'decimal:2'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(InvestmentProject::class, 'project_id');
    }
}
