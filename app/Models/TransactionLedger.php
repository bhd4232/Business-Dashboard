<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class TransactionLedger extends Model
{
    use BelongsToCompany;

    public const DIRECTIONS = [
        'in' => 'In',
        'out' => 'Out',
    ];

    public const TYPES = [
        'customer_payment' => 'Customer Payment',
        'supplier_payment' => 'Supplier Payment',
        'expense' => 'Expense',
        'income' => 'Income',
        'voucher_credit' => 'Voucher Credit',
        'voucher_debit' => 'Voucher Debit',
        'fund_transfer' => 'Fund Transfer',
        'fund_transfer_cost' => 'Fund Transfer Cost',
    ];

    /** How each note written by the system starts, and the translated sentence for it. */
    private const SYSTEM_NOTES = [
        'Expense' => 'Expense :number',
        'Customer payment' => 'Customer payment :number',
        'Supplier payment' => 'Supplier payment :number',
        'Order payment' => 'Order payment :number',
        'Voucher' => 'Voucher :number',
        'Transaction cost for fund transfer' => 'Transaction cost for fund transfer :number',
    ];

    protected $fillable = [
        'company_id',
        'account_id',
        'type',
        'direction',
        'amount',
        'reference_type',
        'reference_id',
        'transaction_date',
        'note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (TransactionLedger $ledger): void {
            $ledger->company_id ??= $ledger->account?->company_id;
        });

        static::saving(function (TransactionLedger $ledger): void {
            if ((float) $ledger->amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => __('Transaction amount must be greater than zero.'),
                ]);
            }
        });

        static::saved(function (TransactionLedger $ledger): void {
            if ($ledger->wasChanged('account_id')) {
                Account::find($ledger->getOriginal('account_id'))?->syncCurrentBalance();
            }

            $ledger->account?->syncCurrentBalance();
        });

        static::deleted(function (TransactionLedger $ledger): void {
            $ledger->account?->syncCurrentBalance();
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * The note the system writes itself ("Expense EXP-…"), said in the screen's language. A note a person typed
     * is returned as it is, and the stored text never changes.
     */
    public static function noteForScreen(?string $note): ?string
    {
        if ($note === null || trim($note) === '') {
            return $note;
        }

        if (preg_match('/^Fund transfer (\S+) (to|from) account #(\d+)$/', $note, $match) === 1) {
            return __($match[2] === 'to' ? 'Fund transfer :number to account :account' : 'Fund transfer :number from account :account', [
                'number' => $match[1],
                'account' => Account::query()->find((int) $match[3])?->name ?? '#'.$match[3],
            ]);
        }

        foreach (self::SYSTEM_NOTES as $start => $key) {
            if (preg_match('/^'.preg_quote($start, '/').' (\S+)$/', $note, $match) === 1) {
                return __($key, ['number' => $match[1]]);
            }
        }

        return $note;
    }
}
