<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One company's Google Sheet connection for investors (owner request
 * 2026-12-30). The sheet is the source of the investor list: new rows make
 * investors (and group deposits), corrected rows correct them in the ERP.
 * See InvestorSheetSyncService.
 */
class InvestorSheetSync extends Model
{
    use BelongsToCompany;

    public const STATUS_OK = 'ok';

    public const STATUS_ISSUES = 'issues';

    public const STATUS_FAILED = 'failed';

    protected $fillable = ['company_id', 'enabled', 'spreadsheet_id', 'tabs', 'service_account_json', 'payment_method', 'run_as_user_id', 'last_synced_at', 'last_status', 'last_summary', 'last_error'];

    protected $casts = ['enabled' => 'boolean', 'tabs' => 'array', 'service_account_json' => 'encrypted', 'last_synced_at' => 'datetime', 'last_summary' => 'array'];

    protected $hidden = ['service_account_json'];

    public function rows(): HasMany
    {
        return $this->hasMany(InvestorSheetRow::class, 'sheet_sync_id');
    }

    public function runAs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_as_user_id');
    }

    /** The service account's e-mail, which the sheet must be shared with. */
    public function serviceAccountEmail(): ?string
    {
        $key = json_decode((string) $this->service_account_json, true);

        return is_array($key) && is_string($key['client_email'] ?? null) ? $key['client_email'] : null;
    }

    public function isReady(): bool
    {
        return filled($this->spreadsheet_id) && $this->serviceAccountEmail() !== null;
    }

    /** The spreadsheet id from a pasted Google Sheets link, or the id itself. */
    public static function spreadsheetIdFrom(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('~/spreadsheets/d/([a-zA-Z0-9_-]+)~', $value, $match)) {
            return $match[1];
        }

        return preg_match('~^[a-zA-Z0-9_-]{20,}$~', $value) ? $value : null;
    }
}
