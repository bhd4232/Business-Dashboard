<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Models\ResellerReferralVisit;
use App\Models\ResellerTeamCommission;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a leader (and staff) see about a team: the members, what they bought and the leader's share. Never a member's
 * phone, customers, own profit or balance.
 */
class ResellerTeamOverviewService
{
    /** A member counts as active when an order of theirs was delivered in this many days. */
    public const ACTIVE_DAYS = 30;

    /**
     * @return array{members: int, active: int, purchases_month: float, pending: float, earned: float, held: float}
     */
    public function figures(Customer $leader): array
    {
        $team = app(ResellerTeamService::class);

        return [
            'members' => $this->members($leader)->where('reseller_status', 'approved')->count(),
            'active' => (int) $this->delivered($leader)
                ->where('payable_at', '>=', LocalTime::now()->subDays(self::ACTIVE_DAYS))
                ->distinct()
                ->count('member_id'),
            'purchases_month' => round((float) $this->delivered($leader)
                ->where('payable_at', '>=', LocalTime::now()->startOfMonth())
                ->toBase()
                ->selectRaw('sum(company_amount + amount) as total')
                ->value('total'), 2),
            ...$team->balances($leader),
        ];
    }

    /**
     * From a click on the link to a member who sells: clicks (one per visitor a day), applications, approved, active
     * (at least one delivered order).
     *
     * @return array{clicks: int, applied: int, approved: int, selling: int}
     */
    public function funnel(Customer $leader): array
    {
        return [
            'clicks' => ResellerReferralVisit::query()->where('company_id', $leader->company_id)->where('leader_id', $leader->getKey())->count(),
            'applied' => $this->members($leader)->count(),
            'approved' => $this->members($leader)->where('reseller_status', 'approved')->count(),
            'selling' => (int) $this->delivered($leader)->distinct()->count('member_id'),
        ];
    }

    /**
     * The members, newest first, with their delivered orders, what those orders' products cost them (the team price)
     * and the leader's share of them.
     *
     * @return Collection<int, array{id: int, name: string, store: string, status: string, joined_at: mixed, orders: int, purchases: float, share: float}>
     */
    public function memberRows(Customer $leader, ?int $limit = null): Collection
    {
        $members = $this->members($leader)
            ->whereIn('reseller_status', ['approved', 'pending'])
            ->orderByDesc('referred_at')
            ->orderByDesc('id')
            ->when($limit, fn (Builder $query) => $query->limit($limit))
            ->get(['id', 'company_id', 'name', 'business_name', 'reseller_store_name', 'reseller_status', 'referred_at']);

        $orders = Order::query()
            ->where('company_id', $leader->company_id)
            ->whereIn('reseller_customer_id', $members->modelKeys())
            ->delivered()
            ->toBase()
            ->selectRaw('reseller_customer_id as member_id, count(*) as total')
            ->groupBy('reseller_customer_id')
            ->pluck('total', 'member_id');
        $money = $this->delivered($leader)
            ->whereIn('member_id', $members->modelKeys())
            ->toBase()
            ->selectRaw('member_id, sum(company_amount + amount) as purchases, sum(amount - forfeited_amount) as share')
            ->groupBy('member_id')
            ->get()
            ->keyBy('member_id');

        return $members->map(fn (Customer $member): array => [
            'id' => (int) $member->getKey(),
            'name' => (string) $member->name,
            'store' => (string) ($member->reseller_store_name ?: $member->business_name),
            'status' => (string) $member->reseller_status,
            'joined_at' => $member->referred_at,
            'orders' => (int) ($orders[$member->getKey()] ?? 0),
            'purchases' => round((float) ($money->get($member->getKey())?->purchases ?? 0), 2),
            'share' => round((float) ($money->get($member->getKey())?->share ?? 0), 2),
        ])->values();
    }

    /** @return Builder<Customer> */
    public function members(Customer $leader): Builder
    {
        return Customer::query()
            ->where('company_id', $leader->company_id)
            ->where('referred_by_customer_id', $leader->getKey());
    }

    /** @return Builder<ResellerTeamCommission> */
    protected function delivered(Customer $leader): Builder
    {
        return ResellerTeamCommission::query()
            ->where('company_id', $leader->company_id)
            ->where('leader_id', $leader->getKey())
            ->where('status', ResellerCommission::STATUS_PAYABLE);
    }
}
