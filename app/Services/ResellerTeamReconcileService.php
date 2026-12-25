<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ResellerCommission;
use App\Models\ResellerTeamCommission;
use App\Support\MoneyFormatter;
use Illuminate\Support\Collection;

/**
 * Checks the team leaders' ledger against the orders it was made from: every row, and every order whose lines carry a
 * leader's share. The sums are worked out again here, on purpose without ResellerTeamService, so a mistake there shows.
 *
 * A delivered order's share is final (the ledger's rule), so a difference there is only reported; anything on a running,
 * returned or cancelled order can be booked again with the ordinary sync.
 */
class ResellerTeamReconcileService
{
    public function __construct(protected ResellerCommissionService $commissions) {}

    /**
     * The company context must be set to $company.
     *
     * @return Collection<int, array{order_id: int, order_number: string, problem: string, fixable: bool}>
     */
    public function check(Company $company): Collection
    {
        $problems = new Collection;

        ResellerTeamCommission::query()
            ->where('company_id', $company->getKey())
            ->with(['order.items', 'leader', 'member'])
            ->lazyById(200)
            // An order in Trash keeps its row until it is restored or removed for good.
            ->filter(fn (ResellerTeamCommission $row): bool => $row->order !== null)
            ->each(function (ResellerTeamCommission $row) use ($problems): void {
                $final = $row->status === ResellerCommission::STATUS_PAYABLE
                    && $this->commissions->statusFor($row->order) === ResellerCommission::STATUS_PAYABLE;

                foreach ($this->rowProblems($row) as $problem) {
                    $problems->push($this->problem($row->order, $problem, ! $final));
                }
            });

        Order::query()
            ->where('company_id', $company->getKey())
            ->whereNotNull('reseller_customer_id')
            ->whereHas('items', fn ($items) => $items->where('reseller_team_share', '>', 0))
            ->whereDoesntHave('teamCommission')
            ->with('reseller')
            ->lazyById(200)
            ->each(function (Order $order) use ($problems): void {
                $problems->push($this->problem($order, 'The order has a leader\'s share but no row in the ledger.', $order->reseller?->referred_by_customer_id !== null));
            });

        return $problems->sortBy('order_id')->values();
    }

    /** Books the orders again that can be. Returns how many were. */
    public function fix(Company $company): int
    {
        $orders = Order::query()->whereKey($this->check($company)->where('fixable', true)->pluck('order_id')->unique())->get();
        $orders->each(fn (Order $order) => app(ResellerTeamService::class)->sync($order, $this->commissions->statusFor($order)));

        return $orders->count();
    }

    /** @return list<string> */
    protected function rowProblems(ResellerTeamCommission $row): array
    {
        $order = $row->order;
        $status = $this->commissions->statusFor($order);
        $amount = self::paisa($row->amount);
        $held = self::paisa($row->held_amount);
        $problems = [];

        if ($row->status !== $status) {
            $problems[] = "The row is {$row->status}, the order is {$status}.";
        }

        if ((int) $row->member_id !== (int) $order->reseller_customer_id && $row->member_id !== null) {
            $problems[] = 'The row is for another reseller than the order.';
        }

        if ($row->member && (int) $row->member->referred_by_customer_id !== (int) $row->leader_id) {
            $problems[] = 'The row is for another leader than the reseller\'s.';
        }

        // A cancelled order pays nothing, whatever its lines say now.
        if ($row->status !== ResellerCommission::STATUS_CANCELLED) {
            $lines = $order->items->filter(fn (OrderItem $line): bool => (float) $line->reseller_team_share > 0);
            $price = fn (OrderItem $line): int => self::paisa($order->isResellerPrepaid() ? $line->unit_price : $line->reseller_base_price);
            $share = (int) $lines->sum(fn (OrderItem $line): int => self::paisa($line->reseller_team_share) * (int) $line->quantity);
            $company = (int) $lines->sum(fn (OrderItem $line): int => ($price($line) - self::paisa($line->reseller_team_share)) * (int) $line->quantity);

            if ($share !== $amount) {
                $problems[] = 'The leader\'s share is '.self::money($amount).' in the ledger and '.self::money($share).' on the order.';
            }

            if ($company !== self::paisa($row->company_amount)) {
                $problems[] = 'The company\'s part is '.self::money(self::paisa($row->company_amount)).' in the ledger and '.self::money($company).' on the order.';
            }

            if ($lines->contains(fn (OrderItem $line): bool => self::paisa($line->reseller_team_share) >= $price($line))) {
                $problems[] = 'A line\'s leader share is not smaller than what the reseller pays for it.';
            }
        }

        if ($held < 0 || $held + self::paisa($row->forfeited_amount) > $amount) {
            $problems[] = 'More is on hold or not paid than the share itself.';
        }

        if ($held > 0 && ! $row->leader?->isBlockedLeader()) {
            $problems[] = 'The share is on hold, but the leader is not blocked.';
        }

        if ($row->status === ResellerCommission::STATUS_PENDING && $row->hold_decision === null && $held < $amount && $row->leader?->isBlockedLeader()) {
            $problems[] = 'The leader is blocked, but the share is not on hold.';
        }

        return $problems;
    }

    /** @return array{order_id: int, order_number: string, problem: string, fixable: bool} */
    protected function problem(Order $order, string $problem, bool $fixable): array
    {
        return ['order_id' => (int) $order->getKey(), 'order_number' => (string) $order->order_number, 'problem' => $problem, 'fixable' => $fixable];
    }

    protected static function paisa(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    protected static function money(int $paisa): string
    {
        return MoneyFormatter::number($paisa / 100);
    }
}
