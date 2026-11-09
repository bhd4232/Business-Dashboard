<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class InvestorSecurityInstrument extends Model
{
    use BelongsToCompany, SoftDeletes;

    public const CHEQUE_STATUSES = ['held_by_investor' => 'Held by investor', 'returned' => 'Returned', 'cashed' => 'Cashed'];

    protected $fillable = ['company_id', 'investment_id', 'contract_date', 'contract_reference', 'stamp_serial_numbers', 'cheque_number', 'cheque_bank_name', 'cheque_branch', 'cheque_account_number', 'cheque_account_holder', 'cheque_amount', 'cheque_status', 'guarantor_name', 'guarantor_nid', 'guarantor_phone', 'guarantor_relation', 'guarantor_address', 'investor_signed_cheque_terms', 'contract_document_path'];

    // guarantor_nid is encrypted at rest (v3 P3) -- see Investor::$casts for
    // the same pattern on nid_number / nominee_nid_or_passport.
    protected $casts = ['cheque_amount' => 'decimal:2', 'contract_date' => 'date', 'stamp_serial_numbers' => 'array', 'investor_signed_cheque_terms' => 'boolean', 'guarantor_nid' => 'encrypted'];

    protected static function booted(): void
    {
        static::saving(function (self $instrument): void {
            $investment = Investment::query()->find($instrument->investment_id);

            if (! $investment) {
                throw new LogicException('A security instrument requires an investment.');
            }

            $instrument->company_id = $investment->company_id;

            if (blank($instrument->contract_document_path)) {
                return;
            }

            $company = Company::query()->find($instrument->company_id);

            if (! $company || ! str_starts_with((string) $instrument->contract_document_path, $company->storageRoot().'/private/investor-contracts/')) {
                throw new LogicException('Investor contracts must use the owning company private storage path.');
            }
        });
    }

    public function investment()
    {
        return $this->belongsTo(Investment::class);
    }
}
