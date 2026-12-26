<?php

namespace App\Services;

use App\Models\Company;
use App\Models\FundSource;
use App\Models\ResellerPayoutRequest;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks a reseller withdrawal paid and books it in Finance in one step
 * (owner, 2026-09-28: every paid withdrawal gets a voucher automatically).
 *
 * The voucher is a `business_expense` debit: a reseller's commission is a
 * selling cost, so once Finance approves the voucher through the normal
 * Voucher workflow it becomes an Expense and leaves the chosen fund
 * source's account. Unlike the investment payouts, booking is not
 * optional here — if the voucher can't be created, nothing is marked paid.
 */
class ResellerPayoutService
{
    public function __construct(protected VoucherService $vouchers) {}

    /**
     * The person who pays the resellers (owner request 2026-11-20): the user named in Reseller Settings, if they can
     * still verify and approve vouchers here; else the first active super admin. Null when there is nobody.
     */
    public function payer(int $companyId): ?User
    {
        $chosen = StorefrontSetting::withoutGlobalScopes()->where('company_id', $companyId)->value('reseller_payout_user_id');
        $user = $chosen ? User::query()->find($chosen) : null;

        if ($user && $user->is_active !== false && $user->canVerifyVoucher() && $user->canApproveVoucher() && $user->canAccessCompany($companyId)) {
            return $user;
        }

        return User::query()->where('role', 'super_admin')->where('is_active', true)->orderBy('id')->get()
            ->first(fn (User $candidate): bool => $candidate->isSuperAdmin() && $candidate->canAccessCompany($companyId));
    }

    /**
     * A reseller asked to withdraw (owner request 2026-11-20): a pending debit voucher is made for the person who
     * pays, so they pay from it and approve it, which marks the request paid (VoucherLinkedPayoutsService). The
     * account and category are those of the last payout that was paid, when there is one; otherwise the payer
     * chooses them on the voucher (approval is refused until they have). Never throws: a reseller's request must not
     * be lost over a voucher, and without a voucher "Mark paid" still makes one as before. Returns null then.
     */
    public function openVoucher(ResellerPayoutRequest $request): ?Voucher
    {
        try {
            if ($request->voucher_id) {
                return $request->voucher;
            }

            $payer = $this->payer((int) $request->company_id);
            $company = Company::query()->find($request->company_id);

            if (! $payer || ! $company) {
                return null;
            }

            $reseller = $request->reseller;
            $last = ResellerPayoutRequest::withoutGlobalScopes()
                ->where('company_id', $request->company_id)->where('status', ResellerPayoutRequest::STATUS_PAID)->whereNotNull('voucher_id')
                ->latest('paid_at')->first()?->voucher;

            $voucher = Voucher::query()->create([
                'company_id' => $request->company_id,
                'voucher_number' => Voucher::nextVoucherNumber(Voucher::TYPE_DEBIT, $company),
                'type' => Voucher::TYPE_DEBIT,
                'status' => Voucher::STATUS_PENDING,
                'transaction_type' => 'business_expense',
                'amount' => (float) $request->amount,
                'fund_source_id' => $last?->fund_source_id,
                'account_id' => $last?->account_id,
                'expense_category_id' => $last?->expense_category_id,
                'payment_method' => $request->method,
                'confirmation_source' => 'manual',
                'purpose' => 'Reseller profit payout — '.($reseller?->business_name ?: $reseller?->name).' ('.$reseller?->phone.') — request #'.$request->getKey()
                    .' — send to '.(ResellerPayoutRequest::METHODS[$request->method] ?? $request->method).': '.$request->account_details,
                'submitted_by' => $payer->getKey(),
            ]);

            $request->forceFill(['voucher_id' => $voucher->getKey()])->saveQuietly();

            return $voucher;
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * The payer shows the payment on the request's voucher (owner request 2026-11-21): the transaction ID, a
     * screenshot, or both, and the voucher is verified. $screenshotPath is the stored path of the uploaded file.
     */
    public function verifyWithEvidence(ResellerPayoutRequest $request, ?string $transactionId, ?string $screenshotPath, User $user): Voucher
    {
        $voucher = $request->voucher;

        if (! $voucher || ! $voucher->isPending()) {
            throw ValidationException::withMessages(['status' => __('This withdrawal request has no voucher waiting to be verified.')]);
        }

        if (filled(trim((string) $transactionId))) {
            $voucher->update(['transaction_id' => trim((string) $transactionId)]);
        }

        if (filled($screenshotPath)) {
            $voucher->attachments()->create(['file_path' => $screenshotPath, 'label' => 'Payment Screenshot']);
        }

        $this->vouchers->verify($voucher->refresh(), $user);

        return $voucher;
    }

    /**
     * The payer approves the verified voucher: if it does not yet say which account the money leaves and which
     * category it is, they choose them now ($data fund_source_id / expense_category_id); the request is then paid.
     *
     * @param  array{fund_source_id?: int|string|null, expense_category_id?: int|string|null}  $data
     */
    public function approveWithDetails(ResellerPayoutRequest $request, array $data, User $user): Voucher
    {
        $voucher = $request->voucher;

        if (! $voucher || ! in_array($voucher->status, [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED], true)) {
            throw ValidationException::withMessages(['status' => __('This withdrawal request has no voucher waiting to be approved.')]);
        }

        $this->completeAndApprove($voucher, $data, $user);

        $request->refresh();

        return $voucher;
    }

    /**
     * Writes what the payer chose onto the voucher and approves it, both or neither: a refused approval (not enough
     * money in the account, say) must not leave that account on the voucher, or no other could be chosen.
     *
     * @param  array{fund_source_id?: int|string|null, expense_category_id?: int|string|null}  $data
     */
    public function completeAndApprove(Voucher $voucher, array $data, User $user): void
    {
        DB::transaction(function () use ($voucher, $data, $user): void {
            $this->completeApprovalDetails($voucher, $data);
            $this->vouchers->approve($voucher->refresh(), $user);
        });
    }

    /** Writes the account (from the fund source) and category the payer chose onto a voucher that lacks them. */
    protected function completeApprovalDetails(Voucher $voucher, array $data): void
    {
        $update = [];

        if (blank($voucher->account_id) && filled($data['fund_source_id'] ?? null)) {
            $fundSource = $this->fundSourceFor($data['fund_source_id'], (int) $voucher->company_id);

            $update['fund_source_id'] = $fundSource->getKey();
            $update['account_id'] = $fundSource->account_id;
        }

        if (blank($voucher->expense_category_id) && filled($data['expense_category_id'] ?? null)) {
            $update['expense_category_id'] = $data['expense_category_id'];
        }

        if ($update !== []) {
            $voucher->update($update);
        }
    }

    /** The chosen fund source: it must have an account, and be this company's own money. */
    protected function fundSourceFor(int|string $id, int $companyId): FundSource
    {
        $fundSource = FundSource::query()->findOrFail($id);

        if (! $fundSource->account_id) {
            throw ValidationException::withMessages(['fund_source_id' => __('This fund source has no linked account.')]);
        }

        if ((int) $fundSource->company_id !== $companyId) {
            throw ValidationException::withMessages(['fund_source_id' => __('Choose a fund source of this company.')]);
        }

        return $fundSource;
    }

    /** Whether the voucher still needs the account or the category chosen before it can be approved. */
    public function needsApprovalDetails(Voucher $voucher): bool
    {
        return blank($voucher->account_id) || blank($voucher->expense_category_id);
    }

    /**
     * @param  array{payment_reference: string, fund_source_id: int|string, expense_category_id: int|string, admin_note?: string|null}  $data
     */
    public function markPaid(ResellerPayoutRequest $request, array $data, User $user): Voucher
    {
        return DB::transaction(function () use ($request, $data, $user): Voucher {
            $locked = ResellerPayoutRequest::query()->lockForUpdate()->findOrFail($request->getKey());

            if (! in_array($locked->status, [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED], true)) {
                throw ValidationException::withMessages([
                    'status' => __('This withdrawal request has already been processed.'),
                ]);
            }

            $fundSource = $this->fundSourceFor($data['fund_source_id'], (int) $locked->company_id);

            $reseller = $locked->reseller;

            $voucher = $this->vouchers->submit([
                'company_id' => $locked->company_id,
                'type' => Voucher::TYPE_DEBIT,
                'transaction_type' => 'business_expense',
                'amount' => (float) $locked->amount,
                'fund_source_id' => $fundSource->getKey(),
                'account_id' => $fundSource->account_id,
                'expense_category_id' => $data['expense_category_id'],
                'payment_method' => $locked->method,
                'transaction_id' => $data['payment_reference'],
                'confirmation_source' => 'manual',
                'purpose' => 'Reseller profit payout — '.($reseller?->business_name ?: $reseller?->name).' ('.$reseller?->phone.') — request #'.$locked->getKey(),
                'remarks' => $data['admin_note'] ?? null,
            ], $user);

            $locked->update([
                'status' => ResellerPayoutRequest::STATUS_PAID,
                'payment_reference' => $data['payment_reference'],
                'admin_note' => $data['admin_note'] ?? $locked->admin_note,
                'approved_at' => $locked->approved_at ?? now(),
                'paid_at' => now(),
                'processed_by' => $user->getKey(),
                'voucher_id' => $voucher->getKey(),
            ]);

            $request->setRawAttributes($locked->getAttributes());

            return $voucher;
        });
    }
}
