<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ResellerCommission;
use App\Models\ResellerTeamApplication;
use App\Models\ResellerTeamCommission;
use App\Models\StorefrontSetting;
use App\Support\ModuleGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The team leader program's money (21_RESELLER_TEAM_REFERRAL_PLAN.md): keeps one ResellerTeamCommission row per
 * order of a team member, and holds or releases a leader's share when staff block them.
 *
 * The rules, all the owner's (2026-12-18): one level only; the share is the part of the member's buying price above
 * the company's own price, so the company never pays it; it is earned only on a delivered order; a blocked leader's
 * share is held, their own profit is not touched and the members' prices stay.
 */
class ResellerTeamService
{
    /** Cached once true: the table never disappears after migrating. */
    protected static bool $tableExists = false;

    /** Called with every save of a reseller's order (ResellerCommissionService::sync()). Running it again changes nothing. */
    public function sync(Order $order, string $status): void
    {
        if (! self::$tableExists && ! (self::$tableExists = Schema::hasTable('reseller_team_commissions'))) {
            return;
        }

        $existing = ResellerTeamCommission::withoutGlobalScopes()->where('order_id', $order->getKey())->first();
        $member = $order->reseller_customer_id
            ? Customer::withoutGlobalScopes()->where('company_id', $order->company_id)->find($order->reseller_customer_id)
            : null;
        $leader = $member?->referred_by_customer_id
            ? Customer::withoutGlobalScopes()->where('company_id', $order->company_id)->find($member->referred_by_customer_id)
            : null;

        // Delivered and booked: the amount is final. Only a return or a cancellation still changes the row.
        if ($existing?->status === ResellerCommission::STATUS_PAYABLE && $status === ResellerCommission::STATUS_PAYABLE) {
            return;
        }

        $lines = $leader
            ? $order->items()->withoutGlobalScopes()->where('reseller_team_share', '>', 0)->get()
            : new Collection;

        if ($lines->isEmpty()) {
            $existing?->delete();

            return;
        }

        if ($existing && $status === ResellerCommission::STATUS_CANCELLED) {
            $existing->fill(['status' => $status, 'payable_at' => null])->save();

            return;
        }

        $prepaid = $order->isResellerPrepaid();
        $share = $lines->sum(fn (OrderItem $line): int => self::paisa($line->reseller_team_share) * (int) $line->quantity);
        $paid = $lines->sum(fn (OrderItem $line): int => self::paisa($prepaid ? $line->unit_price : $line->reseller_base_price) * (int) $line->quantity);
        $amount = $share / 100;

        $row = $existing ?? new ResellerTeamCommission(['order_id' => $order->getKey()]);
        // An order moved to another reseller is a new matter for its new leader.
        $decision = (int) $row->leader_id === (int) $leader->getKey() ? $row->hold_decision : null;
        $row->fill([
            'company_id' => $order->company_id,
            'leader_id' => $leader->getKey(),
            'member_id' => $member->getKey(),
            'company_amount' => ($paid - $share) / 100,
            'amount' => $amount,
            'held_amount' => $decision === null && $leader->isBlockedLeader() ? $amount : 0,
            'forfeited_amount' => $decision === ResellerTeamCommission::DECISION_FORFEITED ? $amount : 0,
            'hold_decision' => $decision,
            'status' => $status,
            'payable_at' => $status === ResellerCommission::STATUS_PAYABLE ? now() : null,
        ])->save();
    }

    /**
     * A leader's share: waiting for delivery, theirs to withdraw, and on hold. All zero for anyone else.
     *
     * @return array{pending: float, earned: float, held: float}
     */
    public function balances(Customer $leader): array
    {
        if (! self::$tableExists && ! (self::$tableExists = Schema::hasTable('reseller_team_commissions'))) {
            return ['pending' => 0.0, 'earned' => 0.0, 'held' => 0.0];
        }

        $sums = $this->rows($leader)
            ->where('status', '!=', ResellerCommission::STATUS_CANCELLED)
            ->toBase()
            ->selectRaw('status, sum(amount - held_amount - forfeited_amount) as net, sum(held_amount) as held')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return [
            'pending' => round((float) ($sums->get(ResellerCommission::STATUS_PENDING)?->net ?? 0), 2),
            'earned' => round((float) ($sums->get(ResellerCommission::STATUS_PAYABLE)?->net ?? 0), 2),
            'held' => round((float) $sums->sum('held'), 2),
        ];
    }

    /** @return Builder<ResellerTeamCommission> */
    public function rows(Customer $leader): Builder
    {
        return ResellerTeamCommission::withoutGlobalScopes()
            ->where('company_id', $leader->company_id)
            ->where('leader_id', $leader->getKey());
    }

    /**
     * Staff block a leader: their share of running orders, of new ones and what they have not withdrawn yet is put on
     * hold. Their own profit stays theirs: never more is held than what is left in their balance, newest orders first,
     * so the balance cannot go below zero because of a block. A withdrawal already asked for is not touched.
     */
    public function block(Customer $leader, string $reason): void
    {
        $this->forLeader($leader, function (Customer $leader) use ($reason): void {
            abort_unless($leader->team_leader_status === Customer::LEADER_APPROVED, 422);

            $left = max(0, self::paisa(app(ResellerCommissionService::class)->balances($leader)['available']));
            $leader->forceFill([
                'team_leader_status' => Customer::LEADER_BLOCKED,
                'team_leader_blocked_at' => now(),
                'team_leader_block_reason' => trim($reason),
            ])->save();

            foreach ($this->rows($leader)->where('status', ResellerCommission::STATUS_PENDING)->whereNull('hold_decision')->lockForUpdate()->get() as $row) {
                $row->update(['held_amount' => $row->amount]);
            }

            $payable = $this->rows($leader)
                ->where('status', ResellerCommission::STATUS_PAYABLE)
                ->whereNull('hold_decision')
                ->orderByDesc('payable_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            foreach ($payable as $row) {
                $hold = min($left, self::paisa($row->amount));
                $left -= $hold;
                $row->update(['held_amount' => $hold / 100]);
            }

            $this->log('reseller_team_leader_blocked', $leader, $reason, ['held' => $this->balances($leader)['held']]);
            app(ResellerNotificationService::class)->notify(ResellerNotificationService::EVENT_LEADER_BLOCKED, $leader);
        });
    }

    /** The appeal is accepted: the leader is active again and everything still on hold is theirs (pending or payable, as its order is). */
    public function unblock(Customer $leader, string $reason): void
    {
        $this->forLeader($leader, function (Customer $leader) use ($reason): void {
            abort_unless($leader->isBlockedLeader(), 422);

            $held = $this->balances($leader)['held'];
            $leader->forceFill([
                'team_leader_status' => Customer::LEADER_APPROVED,
                'team_leader_blocked_at' => null,
                'team_leader_block_reason' => null,
            ])->save();
            $this->rows($leader)->where('held_amount', '>', 0)->update(['held_amount' => 0, 'updated_at' => now()]);

            $this->log('reseller_team_leader_unblocked', $leader, $reason, ['released' => $held]);
            app(ResellerNotificationService::class)->notify(ResellerNotificationService::EVENT_LEADER_UNBLOCKED, $leader);
        });
    }

    /**
     * The appeal is turned down, or nobody appealed: what happens to held money is decided by staff each time
     * (owner rule 2026-12-18), row by row, with a reason. Rows that are no longer on hold are left alone.
     *
     * @param  list<int>  $rowIds
     * @return int how many rows were decided
     */
    public function decideHeld(Customer $leader, array $rowIds, bool $release, string $reason): int
    {
        return $this->forLeader($leader, function (Customer $leader) use ($rowIds, $release, $reason): int {
            $rows = $this->rows($leader)->onHold()->whereKey($rowIds)->lockForUpdate()->get();
            $total = 0;

            foreach ($rows as $row) {
                $total += self::paisa($row->held_amount);
                $row->update([
                    'forfeited_amount' => $release ? $row->forfeited_amount : $row->held_amount,
                    'held_amount' => 0,
                    'hold_decision' => $release ? ResellerTeamCommission::DECISION_RELEASED : ResellerTeamCommission::DECISION_FORFEITED,
                ]);
            }

            if ($rows->isNotEmpty()) {
                $this->log($release ? 'reseller_team_share_released' : 'reseller_team_share_forfeited', $leader, $reason, [
                    'amount' => $total / 100,
                    'orders' => $rows->pluck('order_id')->all(),
                ]);
            }

            return $rows->count();
        });
    }

    /** The company's settings row the program is managed on (Reseller Settings). */
    public static function setting(?Customer $reseller): ?StorefrontSetting
    {
        return $reseller?->company?->storefrontSetting;
    }

    public static function enabledFor(?Customer $reseller): bool
    {
        return (bool) self::setting($reseller)?->reseller_team_enabled;
    }

    /** Whether the team pages have a place in the staff menu: the program is on, or somebody has applied since it was. */
    public static function usedHere(): bool
    {
        return ModuleGuard::run('admin.reseller-team.navigation', fn (): bool => StorefrontSetting::query()->where('reseller_team_enabled', true)->exists()
            || ResellerTeamApplication::query()->exists(), false);
    }

    /**
     * One change at a time per leader, under the same lock a withdrawal takes, so money cannot be asked for and held
     * at the same moment.
     *
     * @template T
     *
     * @param  \Closure(Customer): T  $change
     * @return T
     */
    protected function forLeader(Customer $leader, \Closure $change): mixed
    {
        $result = Cache::lock('reseller-payout:'.$leader->getKey(), 10)->block(5, fn () => DB::transaction(
            fn () => $change(Customer::withoutGlobalScopes()->lockForUpdate()->findOrFail($leader->getKey())),
        ));
        $leader->refresh();

        return $result;
    }

    /** @param  array<string, mixed>  $values */
    protected function log(string $action, Customer $leader, string $reason, array $values): void
    {
        app(AuditLogService::class)->record($action, $leader, null, ['reason' => trim($reason)] + $values);
    }

    protected static function paisa(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
