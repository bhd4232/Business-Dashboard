<?php

namespace App\Services;

use App\Models\ChannelPartner;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payment accounts of investors and channel partners
 * (15_INVESTOR_PORTAL_IMPLEMENTATION_PLAN.md Phase 3). One added from the
 * portal waits for staff; approving one makes it the default, so a bank
 * change is simply a new account that staff approve.
 */
class InvestorBankAccountService
{
    public function __construct(protected AuditLogService $audit) {}

    /** @param  array<string, mixed>  $data */
    public function add(Investor|ChannelPartner $holder, array $data, string $source = 'portal'): InvestorBankAccount
    {
        $type = $data['type'] ?? null;

        if ($type === InvestorBankAccount::TYPE_BANK) {
            foreach (['bank_name', 'branch_name', 'account_name', 'account_number', 'routing_number'] as $field) {
                if (blank($data[$field] ?? null)) {
                    throw ValidationException::withMessages(["data.{$field}" => __('This field is required for a bank account.')]);
                }
            }

            if (! preg_match('/^\d{9}$/', (string) $data['routing_number'])) {
                throw ValidationException::withMessages(['data.routing_number' => __('The routing number has 9 digits.')]);
            }
        } elseif ($type === InvestorBankAccount::TYPE_MFS) {
            if (! array_key_exists($data['mfs_provider'] ?? '', InvestorBankAccount::MFS_PROVIDERS) || ! preg_match('/^01\d{9}$/', (string) ($data['mfs_number'] ?? ''))) {
                throw ValidationException::withMessages(['data.mfs_number' => __('Choose the service and enter an 11-digit mobile number (01XXXXXXXXX).')]);
            }
        } else {
            throw ValidationException::withMessages(['data.type' => __('Choose a bank account or mobile banking.')]);
        }

        $account = new InvestorBankAccount([
            'company_id' => $holder->company_id,
            'type' => $type,
            'bank_name' => $type === InvestorBankAccount::TYPE_BANK ? trim((string) $data['bank_name']) : null,
            'branch_name' => $type === InvestorBankAccount::TYPE_BANK ? trim((string) $data['branch_name']) : null,
            'routing_number' => $type === InvestorBankAccount::TYPE_BANK ? (string) $data['routing_number'] : null,
            'account_name' => $type === InvestorBankAccount::TYPE_BANK ? trim((string) $data['account_name']) : null,
            'account_number' => $type === InvestorBankAccount::TYPE_BANK ? preg_replace('/\s+/', '', (string) $data['account_number']) : null,
            'mfs_provider' => $type === InvestorBankAccount::TYPE_MFS ? $data['mfs_provider'] : null,
            'mfs_number' => $type === InvestorBankAccount::TYPE_MFS ? $data['mfs_number'] : null,
            'source' => $source,
        ]);
        $account->holder()->associate($holder);
        $account->save();

        $this->audit->record('investor_bank_account.added', $account, null, ['holder' => class_basename($holder).' #'.$holder->getKey(), 'account' => $account->displayName()]);

        return $account;
    }

    /**
     * A bank account read from an imported investor sheet (owner 2026-11-28): approved at once, because the
     * sheet is the owner's own record, and the one payments go to. An investor who already has an approved
     * payment account keeps it as the default, so an import never silently moves where their money goes.
     * An account number the investor already has is not added again (null).
     *
     * @param  array{bank_name: string, branch_name: string, account_name: string, account_number: string, routing_number: string}  $data
     */
    public function addImported(Investor $holder, array $data, ?User $by): ?InvestorBankAccount
    {
        if ($this->hasAccountNumber($holder, (string) $data['account_number'])) {
            return null;
        }

        $account = $this->add($holder, [...$data, 'type' => InvestorBankAccount::TYPE_BANK], 'import');

        if ($by !== null) {
            $this->approve($account, $by, makeDefault: ! $this->defaultAccount($holder, $account));
        }

        return $account;
    }

    /** Whether the holder already has a waiting or approved account with this number. */
    public function hasAccountNumber(Investor|ChannelPartner $holder, string $number): bool
    {
        $digits = (string) preg_replace('/\D+/', '', $number);

        return $digits !== ''
            && $holder->bankAccounts()
                ->whereIn('status', [InvestorBankAccount::STATUS_PENDING, InvestorBankAccount::STATUS_APPROVED])
                ->get()
                ->contains(fn (InvestorBankAccount $account): bool => preg_replace('/\D+/', '', (string) $account->account_number) === $digits);
    }

    /** The approved account payments go to now, if any (the account being added is not counted). */
    public function defaultAccount(Investor|ChannelPartner $holder, ?InvestorBankAccount $except = null): ?InvestorBankAccount
    {
        return $holder->bankAccounts()
            ->where('status', InvestorBankAccount::STATUS_APPROVED)
            ->where('is_default', true)
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->first();
    }

    /** Approves the account and, unless told otherwise, makes it the one payments go to. */
    public function approve(InvestorBankAccount $account, User $by, bool $makeDefault = true): void
    {
        DB::transaction(function () use ($account, $by, $makeDefault): void {
            if ($makeDefault) {
                InvestorBankAccount::query()
                    ->where('holder_type', $account->holder_type)
                    ->where('holder_id', $account->holder_id)
                    ->whereKeyNot($account->getKey())
                    ->update(['is_default' => false]);
            }

            $account->forceFill([
                'status' => InvestorBankAccount::STATUS_APPROVED,
                'is_default' => $makeDefault,
                'approved_by' => $by->getKey(),
                'approved_at' => now(),
                'rejection_reason' => null,
            ])->save();
        });

        $this->audit->record('investor_bank_account.approved', $account, ['status' => InvestorBankAccount::STATUS_PENDING], ['status' => InvestorBankAccount::STATUS_APPROVED]);
    }

    public function reject(InvestorBankAccount $account, User $by, string $reason): void
    {
        $account->forceFill([
            'status' => InvestorBankAccount::STATUS_REJECTED,
            'is_default' => false,
            'rejection_reason' => trim($reason),
        ])->save();

        $this->audit->record('investor_bank_account.rejected', $account, null, ['reason' => trim($reason), 'by' => $by->getKey()]);
    }
}
