<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the Google Sheet sync last did with one sheet row: the row's content
 * hash (a row is applied again only when it changed in the sheet, so an edit
 * made in the ERP is not overwritten by an unchanged row), the investor it
 * became, and what still needs a person.
 */
class InvestorSheetRow extends Model
{
    use BelongsToCompany;

    public const STATUS_OK = 'ok';

    public const STATUS_ISSUE = 'issue';

    protected $fillable = ['company_id', 'sheet_sync_id', 'tab', 'row_key', 'row_number', 'row_hash', 'investor_id', 'status', 'messages', 'seen_at'];

    protected $casts = ['messages' => 'array', 'seen_at' => 'datetime', 'row_number' => 'integer'];

    public function sync(): BelongsTo
    {
        return $this->belongsTo(InvestorSheetSync::class, 'sheet_sync_id');
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(Investor::class);
    }
}
