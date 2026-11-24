<?php

namespace App\Services\Investment;

use App\Models\Investment;
use App\Models\InvestorGroupMember;
use App\Models\InvestorRequest;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner (2026-11-24): an investor the owner allowed may ask for an emergency
 * withdrawal. When the owner approves it, the whole capital goes out at once
 * (no 60-day notice) and the investor leaves the group now. It reuses
 * `InvestmentWithdrawalService`, so the rule "a withdrawal always has a voucher"
 * and the capital figure (after any earlier loss) are the existing ones. The
 * running cycle's profit is not paid; profit of cycles already settled stays in
 * its payout.
 */
class EmergencyWithdrawalService
{
    public function __construct(private InvestmentWithdrawalService $withdrawals) {}

    /**
     * @param  array{withdrawn_at: string, fund_source_id: int|string, payment_method: string, payment_reference?: string|null, note?: string|null}  $data
     */
    public function withdraw(InvestorRequest $request, User $by, array $data): Voucher
    {
        $investor = $request->investor;

        if (! $investor?->emergency_withdrawal_allowed) {
            throw ValidationException::withMessages(['request' => __('This investor is not allowed to make an emergency withdrawal.')]);
        }

        $data['note'] = trim('Emergency withdrawal. '.($data['note'] ?? ''));

        return DB::transaction(function () use ($request, $data, $by): Voucher {
            $rows = $this->rows($request);

            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['request' => __('There is no active money of this investor to withdraw.')]);
            }

            $first = null;

            foreach ($rows as $row) {
                $voucher = $this->withdrawals->withdraw($row, $data, $by);
                $first ??= $voucher;
            }

            return $first;
        });
    }

    /** What goes out: a group member's current project row, or the investor's active rows of a plain project. */
    private function rows(InvestorRequest $request)
    {
        if ($request->group_id) {
            $member = InvestorGroupMember::query()
                ->where('group_id', $request->group_id)
                ->where('investor_id', $request->investor_id)
                ->where('status', InvestorGroupMember::STATUS_ACTIVE)
                ->first();

            $latest = $member?->investments()->with('project')->active()->get()
                ->sortByDesc(fn (Investment $row): int => (int) ($row->project?->sequence_in_group ?? 0))
                ->first();

            return collect($latest ? [$latest] : []);
        }

        return Investment::query()
            ->where('investor_id', $request->investor_id)
            ->where('project_id', $request->project_id)
            ->active()
            ->get();
    }
}
