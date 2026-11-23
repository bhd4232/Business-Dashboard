<?php

namespace App\Services;

use App\Models\ChannelPartnerPayout;
use App\Models\ProjectSettlement;
use App\Models\ResellerPayoutRequest;
use App\Models\SettlementPayout;
use App\Models\Voucher;
use App\Services\Investment\PayoutCompletionService;
use App\Support\MoneyFormatter;
use Illuminate\Validation\ValidationException;

/**
 * Payouts marked paid together with a voucher (investor settlement payouts,
 * channel-partner payouts, reseller withdrawals). Owner (2026-09-28): when
 * that voucher goes to Trash the payout is unpaid again; restoring the
 * voucher marks it paid again. The voucher link is kept so a restore can find
 * the payout.
 */
class VoucherLinkedPayoutsService
{
    /**
     * The voucher of a reseller's withdrawal request may only be approved (the payer writes "paid" on it) once it
     * holds what the reseller and Finance need: the account and category the money leaves, the transaction ID the
     * reseller sees as the payment reference, and the amount that was asked for (owner request 2026-11-20).
     */
    public function assertReadyToPay(Voucher $voucher): void
    {
        $request = $this->waitingRequest($voucher);

        if (! $request) {
            return;
        }

        if (blank($voucher->account_id) || blank($voucher->expense_category_id)) {
            throw ValidationException::withMessages(['status' => __('Choose the account the money is paid from and the expense category on this voucher before approving it.')]);
        }

        if (! $this->hasEvidence($voucher)) {
            throw ValidationException::withMessages(['status' => __('Enter the transaction ID or add a screenshot of the payment before approving this voucher.')]);
        }

        if (abs((float) $voucher->amount - (float) $request->amount) >= 0.005) {
            throw ValidationException::withMessages(['status' => __('This voucher is for the reseller\'s withdrawal of :amount, so its amount must be the same.', ['amount' => MoneyFormatter::number((float) $request->amount)])]);
        }
    }

    /** A reseller's withdrawal voucher is verified once the payment is shown: its transaction ID or a screenshot. */
    public function assertReadyToVerify(Voucher $voucher): void
    {
        if ($this->waitingRequest($voucher) && ! $this->hasEvidence($voucher)) {
            throw ValidationException::withMessages(['status' => __('Enter the transaction ID or add a screenshot of the payment before verifying this voucher.')]);
        }
    }

    /** The unpaid withdrawal request this voucher is the voucher of, if any. */
    public function waitingRequest(Voucher $voucher): ?ResellerPayoutRequest
    {
        return ResellerPayoutRequest::withoutGlobalScopes()->where('voucher_id', $voucher->getKey())
            ->whereIn('status', [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED])->first();
    }

    /** The payment is shown: a transaction ID or at least one attachment (a screenshot). */
    public function hasEvidence(Voucher $voucher): bool
    {
        return filled(trim((string) $voucher->transaction_id))
            || $voucher->attachments()->withoutGlobalScopes()->exists();
    }

    /**
     * The payer approved the voucher: the reseller's request is paid, with the transaction ID as its reference. The
     * reseller's "your withdrawal was paid" SMS goes from the request's own hook.
     */
    public function voucherApproved(Voucher $voucher): void
    {
        ResellerPayoutRequest::withoutGlobalScopes()->where('voucher_id', $voucher->getKey())
            ->whereIn('status', [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED])->get()
            ->each(fn (ResellerPayoutRequest $request) => $request->update([
                'status' => ResellerPayoutRequest::STATUS_PAID,
                'payment_reference' => filled(trim((string) $voucher->transaction_id)) ? trim((string) $voucher->transaction_id) : null,
                'approved_at' => $request->approved_at ?? now(),
                'paid_at' => now(),
                'processed_by' => $voucher->approved_by,
            ]));
    }

    /**
     * The voucher went to Trash, or was rejected or cancelled (owner,
     * 2026-09-28): the payout that was marked paid with it is unpaid again.
     */
    public function voucherVoided(Voucher $voucher): void
    {
        $settlementIds = [];

        foreach ([SettlementPayout::class, ChannelPartnerPayout::class] as $model) {
            $model::query()->where('voucher_id', $voucher->getKey())->where('payment_status', 'paid')->get()
                ->each(function ($payout) use (&$settlementIds): void {
                    $payout->update(['payment_status' => 'pending', 'paid_at' => null]);
                    $settlementIds[] = $payout->settlement_id;
                });
        }

        // A settlement that was fully paid out has an unpaid payout again.
        ProjectSettlement::query()->whereKey(array_unique($settlementIds))->where('status', 'paid_out')->get()
            ->each(fn (ProjectSettlement $settlement) => $settlement->update(['status' => 'confirmed']));

        // A request marked paid with this voucher is unpaid again (and staff can pay it once more).
        $unpaid = ResellerPayoutRequest::query()->where('voucher_id', $voucher->getKey())->where('status', ResellerPayoutRequest::STATUS_PAID)->get();
        $unpaid->each(fn (ResellerPayoutRequest $request) => $request->update(['status' => ResellerPayoutRequest::STATUS_APPROVED, 'paid_at' => null]));

        // A request whose voucher was rejected, cancelled or removed before it was paid is turned down, with the
        // reason the reseller sees; the amount is available to them again (owner request 2026-11-20).
        $reason = match (true) {
            $voucher->status === Voucher::STATUS_REJECTED => (string) $voucher->rejection_reason,
            $voucher->status === Voucher::STATUS_CANCELLED => __('The payout voucher was cancelled.'),
            default => __('The payout voucher was removed.'),
        };

        ResellerPayoutRequest::query()->where('voucher_id', $voucher->getKey())->whereNotIn('id', $unpaid->modelKeys())
            ->whereIn('status', [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED])->get()
            ->each(fn (ResellerPayoutRequest $request) => $request->update([
                'status' => ResellerPayoutRequest::STATUS_REJECTED,
                'admin_note' => $reason,
                'processed_by' => $voucher->approved_by ?? $voucher->deleted_by ?? $request->processed_by,
            ]));
    }

    public function voucherTrashed(Voucher $voucher): void
    {
        $this->voucherVoided($voucher);
    }

    public function voucherRestored(Voucher $voucher): void
    {
        if ($voucher->isVoid()) {
            return;
        }

        $paidAt = $voucher->created_at?->toDateString() ?? now()->toDateString();
        $settlementIds = [];

        foreach ([SettlementPayout::class, ChannelPartnerPayout::class] as $model) {
            $model::query()->where('voucher_id', $voucher->getKey())->where('payment_status', 'pending')->get()
                // A payout that joined a new payout batch meanwhile is paid by that batch.
                ->reject(fn ($payout): bool => app(PayoutCompletionService::class)->liveBatchItem($payout) !== null)
                ->each(function ($payout) use (&$settlementIds, $paidAt): void {
                    $payout->update(['payment_status' => 'paid', 'paid_at' => $paidAt]);
                    $settlementIds[] = $payout->settlement_id;
                });
        }

        ProjectSettlement::query()->whereKey(array_unique($settlementIds))->where('status', 'confirmed')->get()
            ->each(function (ProjectSettlement $settlement): void {
                if (! $settlement->payouts()->where('payment_status', 'pending')->exists()
                    && ! $settlement->channelPartnerPayouts()->where('payment_status', 'pending')->exists()) {
                    $settlement->update(['status' => 'paid_out']);
                }
            });

        ResellerPayoutRequest::query()->where('voucher_id', $voucher->getKey())->where('status', ResellerPayoutRequest::STATUS_APPROVED)->get()
            ->each(fn (ResellerPayoutRequest $request) => $request->update(['status' => ResellerPayoutRequest::STATUS_PAID, 'paid_at' => $voucher->created_at ?? now()]));

        // A voucher brought back from Trash while still waiting to be paid: its request is waiting again.
        if ($voucher->isPending()) {
            ResellerPayoutRequest::query()->where('voucher_id', $voucher->getKey())->where('status', ResellerPayoutRequest::STATUS_REJECTED)->get()
                ->each(fn (ResellerPayoutRequest $request) => $request->update(['status' => ResellerPayoutRequest::STATUS_REQUESTED, 'admin_note' => null]));
        }
    }
}
