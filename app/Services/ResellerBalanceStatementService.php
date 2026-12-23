<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\ResellerBalanceVoucher;
use App\Models\ResellerCommission;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerTeamCommission;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One reseller's balance as a single statement (owner request 2026-11-15):
 * every movement of the deposit and of the withdrawable earnings in date
 * order, with the balance after each. It only reads the books that already
 * exist (deposit entries, payable profits, withdrawals, balance vouchers), so
 * the last balance always equals deposit + withdrawable earnings
 * (ResellerOwnCourierService::depositBalance() + ResellerCommissionService::balances()['available']).
 *
 * It shows the books as they stand now: a profit that was cancelled after a
 * return, or a withdrawal that was rejected, is no longer part of the balance
 * and is not listed.
 */
class ResellerBalanceStatementService
{
    public const PART_DEPOSIT = 'deposit';

    public const PART_EARNINGS = 'earnings';

    /**
     * @return array{rows: Collection<int, array{date: ?Carbon, part: string, description: string, order: ?string, amount: float, balance: float}>, deposit: float, earnings: float, balance: float}
     */
    public function build(Customer $reseller): array
    {
        $scope = fn ($query) => $query->where('company_id', $reseller->company_id)->where('customer_id', $reseller->getKey());
        $rows = collect();

        foreach ($scope(ResellerDepositEntry::withoutGlobalScopes())->with(['order' => fn ($q) => $q->withoutGlobalScopes()])->get() as $entry) {
            $rows->push($this->row($entry->created_at, self::PART_DEPOSIT, __(ResellerDepositEntry::TYPES[$entry->type] ?? (string) $entry->type), $entry->order?->order_number, (float) $entry->amount, (int) $entry->getKey()));
        }

        foreach ($scope(ResellerCommission::withoutGlobalScopes())->where('status', ResellerCommission::STATUS_PAYABLE)->with(['order' => fn ($q) => $q->withoutGlobalScopes()])->get() as $commission) {
            $rows->push($this->row($commission->payable_at ?? $commission->updated_at, self::PART_EARNINGS, __('Profit of a delivered order'), $commission->order?->order_number, (float) $commission->amount, (int) $commission->getKey()));
        }

        // A team leader's share, as far as it is theirs now (what is on hold is not part of the balance).
        foreach (app(ResellerTeamService::class)->rows($reseller)->where('status', ResellerCommission::STATUS_PAYABLE)->with(['order' => fn ($q) => $q->withoutGlobalScopes()])->get() as $share) {
            /** @var ResellerTeamCommission $share */
            if ($share->net() > 0) {
                $rows->push($this->row($share->payable_at ?? $share->updated_at, self::PART_EARNINGS, __('Team share of a delivered member order'), $share->order?->order_number, $share->net(), (int) $share->getKey()));
            }
        }

        $payouts = $scope(ResellerPayoutRequest::withoutGlobalScopes())
            ->whereIn('status', [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED, ResellerPayoutRequest::STATUS_PAID])
            ->get();

        foreach ($payouts as $payout) {
            $rows->push($this->row($payout->created_at, self::PART_EARNINGS, $payout->status === ResellerPayoutRequest::STATUS_PAID ? __('Withdrawal paid') : __('Withdrawal in process'), null, -(float) $payout->amount, (int) $payout->getKey()));
        }

        foreach ($scope(ResellerBalanceVoucher::withoutGlobalScopes())->with(['order' => fn ($q) => $q->withoutGlobalScopes()])->get() as $voucher) {
            // The deposit part of a voucher is already a deposit entry; only the earnings part is listed here.
            if ((float) $voucher->from_earnings > 0) {
                $rows->push($this->row($voucher->created_at, self::PART_EARNINGS, __('Taken for an order (voucher :number)', ['number' => $voucher->voucher_number]), $voucher->order?->order_number, -(float) $voucher->from_earnings, (int) $voucher->getKey()));
            }

            if ((float) $voucher->earnings_returned > 0) {
                $rows->push($this->row($voucher->updated_at, self::PART_EARNINGS, __('Given back from an order (voucher :number)', ['number' => $voucher->voucher_number]), $voucher->order?->order_number, (float) $voucher->earnings_returned, (int) $voucher->getKey()));
            }
        }

        $balance = 0.0;
        $rows = $rows
            ->sortBy([['date', 'asc'], ['key', 'asc']])
            ->values()
            ->map(function (array $row) use (&$balance): array {
                $balance = round($balance + $row['amount'], 2);

                return [...$row, 'balance' => $balance];
            })
            ->reverse()
            ->values();

        $deposit = round((float) $rows->where('part', self::PART_DEPOSIT)->sum('amount'), 2);
        $earnings = round((float) $rows->where('part', self::PART_EARNINGS)->sum('amount'), 2);

        return ['rows' => $rows, 'deposit' => $deposit, 'earnings' => $earnings, 'balance' => round($deposit + $earnings, 2)];
    }

    /**
     * Only the lines of a period and / or one part. The balance on each line stays the real balance at that moment,
     * so a filtered list still agrees with the full one.
     *
     * @param  array{rows: Collection<int, array<string, mixed>>}  $statement  what build() returned
     * @return Collection<int, array<string, mixed>>
     */
    public function filtered(array $statement, ?string $from = null, ?string $until = null, ?string $part = null): Collection
    {
        $from = filled($from) ? substr($from, 0, 10) : null;
        $until = filled($until) ? substr($until, 0, 10) : null;

        return $statement['rows']->filter(function (array $row) use ($from, $until, $part): bool {
            $day = $row['date']?->copy()->setTimezone(LocalTime::zone())->toDateString();

            return (blank($part) || $row['part'] === $part)
                && ($from === null || ($day !== null && $day >= $from))
                && ($until === null || ($day !== null && $day <= $until));
        })->values();
    }

    /** @return array{date: ?Carbon, part: string, description: string, order: ?string, amount: float, key: int} */
    protected function row(?Carbon $date, string $part, string $description, ?string $order, float $amount, int $key): array
    {
        return ['date' => $date, 'part' => $part, 'description' => $description, 'order' => $order, 'amount' => round($amount, 2), 'key' => $key];
    }
}
