<?php

namespace App\Services\Investment;

use App\Models\Investment;
use App\Models\InvestorGroupMember;
use App\Models\ProjectSettlement;
use App\Models\User;
use App\Models\Voucher;
use App\Services\AuditLogService;
use App\Services\VoucherService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner (2026-11-24): a deposit entered twice (or wrongly) in a group that is already running
 * is moved to Trash, and the money books stay right.
 *
 * What it does, in one transaction: the member's rows in the group's projects and the member go
 * to Trash; the deposit's voucher is cancelled / rejected while it is waiting, and when it is
 * already approved (the money is in the account) an opposite debit voucher of the same amount is
 * made and approved, so the account balance is back where it was. Nothing is erased: the original
 * voucher stays as the record and the reversal explains the way out.
 *
 * Refused when a project the member sits in has a settlement (its profit was worked out with this
 * money), when the member has withdrawn, or when the group is closed.
 */
class GroupDepositCorrectionService
{
    public function __construct(private VoucherService $vouchers) {}

    /** Why this deposit cannot be removed, or null when it can. */
    public function refusal(InvestorGroupMember $member, User $by): ?string
    {
        $member->loadMissing('group');

        if ($member->group === null || $member->group->isClosed()) {
            return __('The group is closed, so its deposits are kept as they are.');
        }

        if ($member->isWithdrawn() || filled($member->withdrawal_voucher_id)) {
            return __('A member who has withdrawn is kept as a record.');
        }

        $projectIds = $member->investments()->pluck('project_id');

        if ($projectIds->isNotEmpty() && ProjectSettlement::query()->whereIn('project_id', $projectIds)->exists()) {
            return __('A project this deposit is part of has already been settled, so the deposit cannot be removed.');
        }

        if ($member->investments()->where('status', Investment::STATUS_WITHDRAWN)->exists()) {
            return __('Part of this deposit has already been withdrawn, so it cannot be removed.');
        }

        $voucher = $member->voucher_id ? Voucher::query()->withoutGlobalScopes()->find($member->voucher_id) : null;

        if ($voucher?->status === Voucher::STATUS_APPROVED && ! $by->canApproveVoucher()) {
            return __('The money of this deposit is already booked. You need the voucher approval permission to reverse it.');
        }

        return null;
    }

    /** @return Voucher|null the reversal voucher, when the money had already been booked */
    public function remove(InvestorGroupMember $member, string $reason, User $by): ?Voucher
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('Write why this deposit is removed.')]);
        }

        return DB::transaction(function () use ($member, $reason, $by): ?Voucher {
            $locked = InvestorGroupMember::query()->lockForUpdate()->findOrFail($member->getKey());

            if ($message = $this->refusal($locked, $by)) {
                throw ValidationException::withMessages(['status' => $message]);
            }

            $locked->loadMissing('investor', 'group');
            $reversal = null;
            $voucher = $locked->voucher_id ? Voucher::query()->withoutGlobalScopes()->lockForUpdate()->find($locked->voucher_id) : null;

            if ($voucher !== null) {
                $reversal = $this->settleVoucher($voucher, $locked, $reason, $by);
            }

            $locked->investments()->get()->each(fn (Investment $row) => $row->delete());

            $locked->removalAllowed = true;
            $locked->delete();

            app(AuditLogService::class)->record('investor_group_deposit_removed', $locked, null, [
                'reason' => $reason,
                'amount' => (float) $locked->amount,
                'voucher_id' => $voucher?->getKey(),
                'reversal_voucher_id' => $reversal?->getKey(),
                'removed_by' => $by->getKey(),
            ]);

            $member->setRawAttributes($locked->getAttributes(), true);

            return $reversal;
        });
    }

    private function settleVoucher(Voucher $voucher, InvestorGroupMember $member, string $reason, User $by): ?Voucher
    {
        if ($voucher->status === Voucher::STATUS_PENDING) {
            $this->vouchers->cancel($voucher);

            return null;
        }

        if ($voucher->status === Voucher::STATUS_VERIFIED) {
            $this->vouchers->reject($voucher, $reason, $by);

            return null;
        }

        if ($voucher->status !== Voucher::STATUS_APPROVED) {
            return null; // rejected / cancelled already: no money moved
        }

        $reversal = $this->vouchers->submit([
            'company_id' => $member->company_id,
            'type' => Voucher::TYPE_DEBIT,
            'transaction_type' => 'investor_payout',
            'amount' => (float) $voucher->amount,
            'fund_source_id' => $voucher->fund_source_id,
            'account_id' => $voucher->account_id,
            'payment_method' => $voucher->payment_method,
            'confirmation_source' => 'manual',
            'purpose' => "Reversal of a wrongly entered deposit — {$member->investor?->name} — {$member->group?->name} ({$member->group?->group_code}) — voucher {$voucher->voucher_number}",
            'remarks' => $reason,
        ], $by);

        $this->vouchers->approve($reversal, $by);

        return $reversal->refresh();
    }
}
