<?php

namespace App\Services\Investment;

use App\Ims\Capital\CapitalCalculator;
use App\Models\CapitalReturn;
use App\Models\ChannelPartnerPayout;
use App\Models\Investment;
use App\Models\InvestorCycleElection;
use App\Models\InvestorGroupMember;
use App\Models\ProjectSettlement;
use App\Models\SettlementPayout;
use App\Models\Voucher;
use Illuminate\Support\Collection;

/**
 * A read-only look through the current company's records for settlements and
 * payouts that do not add up (owner, 2027-01-02). It changes nothing: each
 * finding is a record for a person to open and check.
 */
class SettlementAudit
{
    private const REINVEST_REFERENCE = 'Reinvested from settlement payout #';

    public const LEAVER_NOT_REPAID = 'leaver_not_repaid';

    public const KEPT_AFTER_LEAVING = 'kept_after_leaving';

    public const REINVEST_WITHOUT_CHOICE = 'reinvest_without_choice';

    public const SHARE_MISMATCH = 'share_mismatch';

    public const EXTRA_CAPITAL = 'extra_capital';

    public const UNLINKED_VOUCHER = 'unlinked_voucher';

    public function __construct(private CapitalCalculator $capital) {}

    /** @return Collection<int, array{kind: string, project_id: int|null, settlement_id: int|null, voucher_id: int|null, project: string, person: string, amount: float}> */
    public function findings(): Collection
    {
        return collect()
            ->concat($this->leaversNotRepaid())
            ->concat($this->keptAfterLeaving())
            ->concat($this->reinvestsWithoutChoice())
            ->concat($this->shareMismatches())
            ->concat($this->extraCapital())
            ->concat($this->unlinkedVouchers())
            ->values();
    }

    public static function label(string $kind): string
    {
        return match ($kind) {
            self::LEAVER_NOT_REPAID => __('A member left, but their capital is not in the payout'),
            self::KEPT_AFTER_LEAVING => __('Profit was kept in the group by someone who left'),
            self::REINVEST_WITHOUT_CHOICE => __('A reinvest deposit with no reinvest choice behind it'),
            self::SHARE_MISMATCH => __('The investors\' profit does not match their share'),
            self::EXTRA_CAPITAL => __('A project counts more capital than the member has'),
            self::UNLINKED_VOUCHER => __('A payout voucher that belongs to no payout'),
            default => $kind,
        };
    }

    /** @return Collection<int, array<string, mixed>> */
    private function leaversNotRepaid(): Collection
    {
        return SettlementPayout::query()->with(['settlement.project', 'investor'])->where('principal_returned_amount', 0)->get()
            ->map(function (SettlementPayout $payout): ?array {
                $project = $payout->settlement?->project;

                if (! $project?->group_id) {
                    return null;
                }

                $left = InvestorGroupMember::query()->where('group_id', $project->group_id)->where('investor_id', $payout->investor_id)
                    ->where('leaves_after_sequence', (int) $project->sequence_in_group)->pluck('id');

                if ($left->isEmpty()) {
                    return null;
                }

                $missing = round((float) $project->investments()->whereIn('group_member_id', $left)->sum('amount')
                    - (float) CapitalReturn::query()->paid()->whereIn('group_member_id', $left)->sum('amount'), 2);

                return $missing > 0 ? $this->finding(self::LEAVER_NOT_REPAID, $payout->settlement, (string) $payout->investor?->name, $missing) : null;
            })->filter()->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function keptAfterLeaving(): Collection
    {
        return InvestorCycleElection::query()->whereIn('election', InvestorCycleElection::KEEP_ELECTIONS)
            ->with(['payout.settlement.project', 'payout.investor', 'reinvestmentMember'])->get()
            ->filter(function (InvestorCycleElection $election): bool {
                $sequence = (int) $election->payout?->settlement?->project?->sequence_in_group;
                $leaves = $election->reinvestmentMember?->leaves_after_sequence;

                return (float) $election->payout?->principal_returned_amount > 0 || ($leaves !== null && (int) $leaves <= $sequence);
            })
            ->map(fn (InvestorCycleElection $election): array => $this->finding(self::KEPT_AFTER_LEAVING, $election->payout?->settlement, (string) $election->payout?->investor?->name, (float) $election->reinvest_amount))
            ->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function reinvestsWithoutChoice(): Collection
    {
        $members = InvestorGroupMember::query()->with(['investor', 'group'])
            ->where('payment_reference', 'like', self::REINVEST_REFERENCE.'%')
            ->whereNotIn('id', InvestorCycleElection::query()->whereNotNull('reinvestment_member_id')->select('reinvestment_member_id'))
            ->get();
        $investments = Investment::query()->with(['investor', 'project'])->whereNull('group_member_id')
            ->where('payment_reference', 'like', self::REINVEST_REFERENCE.'%')
            ->whereNotIn('id', InvestorCycleElection::query()->whereNotNull('reinvestment_id')->select('reinvestment_id'))
            ->get();

        return $members->map(fn (InvestorGroupMember $member): array => [
            'kind' => self::REINVEST_WITHOUT_CHOICE, 'project_id' => null, 'settlement_id' => null, 'voucher_id' => null,
            'project' => (string) $member->group?->name, 'person' => (string) $member->investor?->name, 'amount' => (float) $member->amount,
        ])->concat($investments->map(fn (Investment $investment): array => [
            'kind' => self::REINVEST_WITHOUT_CHOICE, 'project_id' => (int) $investment->project_id, 'settlement_id' => null, 'voucher_id' => null,
            'project' => (string) $investment->project?->name, 'person' => (string) $investment->investor?->name, 'amount' => (float) $investment->amount,
        ]));
    }

    /**
     * With a whole-number rate per lakh the total paid can drift from the
     * investors' share by rounding; more than that means the invested money and
     * the purchase total of the report are not the same.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function shareMismatches(): Collection
    {
        return ProjectSettlement::query()->with(['project', 'payouts'])->where('outcome', 'profit')->get()
            ->map(function (ProjectSettlement $settlement): ?array {
                $paid = round((float) $settlement->payouts->sum('profit_share_amount'), 2);
                $pool = (float) $settlement->investor_pool_amount;
                $rounding = max(1.0, (float) $settlement->payouts->sum('investment_amount') / 100000);
                // A company's own money in the project takes its part of the pool, which is then not paid out.
                $companyPart = (float) $settlement->project?->company_contribution_amount > 0 && $paid < $pool;

                return ! $companyPart && abs($paid - $pool) > $rounding
                    ? $this->finding(self::SHARE_MISMATCH, $settlement, '', round($paid - $pool, 2))
                    : null;
            })->filter()->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function extraCapital(): Collection
    {
        return Investment::query()->active()->whereNotNull('group_member_id')->with(['project', 'investor', 'groupMember'])
            ->whereHas('project', fn ($query) => $query->whereIn('status', ['open', 'running'])->whereDoesntHave('settlement'))
            ->get()
            ->map(function (Investment $row): ?array {
                if ($row->groupMember === null) {
                    return null;
                }

                $extra = round((float) $row->amount - $this->capital->forMember($row->groupMember)['outstanding'], 2);

                return $extra > 1 ? [
                    'kind' => self::EXTRA_CAPITAL, 'project_id' => (int) $row->project_id, 'settlement_id' => null, 'voucher_id' => null,
                    'project' => (string) $row->project?->name, 'person' => (string) $row->investor?->name, 'amount' => $extra,
                ] : null;
            })->filter()->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function unlinkedVouchers(): Collection
    {
        return Voucher::query()->where('transaction_type', 'investor_payout')
            ->whereNotIn('status', [Voucher::STATUS_REJECTED, Voucher::STATUS_CANCELLED])
            ->where(fn ($query) => $query->where('purpose', 'like', 'Mudarabah investor payout — %')
                ->orWhere('purpose', 'like', 'Mudarabah channel-partner payout — %'))
            ->whereNotIn('id', SettlementPayout::query()->whereNotNull('voucher_id')->select('voucher_id'))
            ->whereNotIn('id', ChannelPartnerPayout::query()->whereNotNull('voucher_id')->select('voucher_id'))
            ->get()
            ->map(fn (Voucher $voucher): array => [
                'kind' => self::UNLINKED_VOUCHER, 'project_id' => null, 'settlement_id' => null, 'voucher_id' => (int) $voucher->getKey(),
                'project' => (string) $voucher->voucher_number, 'person' => trim(str($voucher->purpose)->after('— ')->toString()), 'amount' => (float) $voucher->amount,
            ])->values();
    }

    /** @return array<string, mixed> */
    private function finding(string $kind, ?ProjectSettlement $settlement, string $person, float $amount): array
    {
        return [
            'kind' => $kind,
            'project_id' => $settlement?->project_id === null ? null : (int) $settlement->project_id,
            'settlement_id' => $settlement === null ? null : (int) $settlement->getKey(),
            'voucher_id' => null,
            'project' => (string) $settlement?->project?->name,
            'person' => $person,
            'amount' => round($amount, 2),
        ];
    }
}
