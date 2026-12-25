<?php

namespace App\Services;

use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerBalanceVoucher;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps one ResellerCommission row per reseller-attributed order in step
 * with that order, and works out a reseller's balances.
 *
 * Owner's rule: commission becomes payable when the order is delivered;
 * a cancelled/returned/refunded order earns nothing.
 */
class ResellerCommissionService
{
    /** Cached once true: the table never disappears after migrating. */
    protected static bool $tableExists = false;

    public function sync(Order $order): void
    {
        // Every order save lands here; a plain (never reseller) order has
        // nothing to sync, so skip the lookup entirely.
        if (! $order->getKey() || (! $order->reseller_customer_id && ! $order->wasChanged('reseller_customer_id'))) {
            return;
        }

        if (! self::$tableExists && ! (self::$tableExists = Schema::hasTable('reseller_commissions'))) {
            return;
        }

        $status = $this->statusFor($order);
        // The team leader's share follows the same order, also when it earns the reseller no profit line (paid in advance).
        app(ResellerTeamService::class)->sync($order, $status);

        $existing = ResellerCommission::withoutGlobalScopes()->where('order_id', $order->getKey())->first();

        $lines = $order->reseller_customer_id
            ? $order->items()->withoutGlobalScopes()->whereNotNull('reseller_base_price')->get()
            : collect();

        if ($lines->isEmpty()) {
            $existing?->delete();

            return;
        }

        // Owner rule (2026-11-16): a discount on a reseller's order is the reseller's own -- the customer is
        // theirs -- so it comes off their sales, and with it their profit, never off what the store gets.
        $sales = round(max(0.0, (float) $lines->sum(fn ($line): float => (float) $line->unit_price * (int) $line->quantity) - (float) $order->discount), 2);
        $base = round((float) $lines->sum(fn ($line): float => (float) $line->reseller_base_price * (int) $line->quantity), 2);

        $commission = $existing ?? new ResellerCommission(['order_id' => $order->getKey()]);
        $commission->fill([
            'company_id' => $order->company_id,
            'customer_id' => $order->reseller_customer_id,
            'sales_amount' => $sales,
            'base_amount' => $base,
            'amount' => max(0, round($sales - $base, 2)),
            'status' => $status,
            'payable_at' => $status === ResellerCommission::STATUS_PAYABLE
                ? ($commission->payable_at ?? now())
                : null,
        ]);
        $commission->save();
    }

    public function statusFor(Order $order): string
    {
        // An order in Trash is not a sale, so it earns nobody anything until it is restored.
        if ($order->trashed()) {
            return ResellerCommission::STATUS_CANCELLED;
        }

        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED], true)) {
            return ResellerCommission::STATUS_CANCELLED;
        }

        if ($order->delivery_status === CourierBooking::STATUS_DELIVERED || $order->status === Order::STATUS_COMPLETED) {
            return ResellerCommission::STATUS_PAYABLE;
        }

        return ResellerCommission::STATUS_PENDING;
    }

    /**
     * Creates a withdrawal request against the reseller's available balance,
     * or returns null when the amount is more than that balance. Serialised
     * per reseller so two quick submissions can't both pass the balance
     * check against the same money. Shared by the storefront account page
     * and the reseller portal.
     */
    public function requestPayout(Customer $reseller, float $amount, string $method, string $accountDetails): ?ResellerPayoutRequest
    {
        $amount = round($amount, 2);

        // Never a zero or negative request: a negative one would add to the balance.
        if ($amount <= 0) {
            return null;
        }

        return Cache::lock('reseller-payout:'.$reseller->getKey(), 10)->block(5, fn (): ?ResellerPayoutRequest => DB::transaction(function () use ($reseller, $amount, $method, $accountDetails): ?ResellerPayoutRequest {
            // The lock every other change of this balance takes (an order paid from it, a cancelled one), taken
            // first, so the balance read below is the newest one.
            Customer::withoutGlobalScopes()->lockForUpdate()->find($reseller->getKey());

            if ($amount > $this->balances($reseller)['available']) {
                return null;
            }

            $request = ResellerPayoutRequest::query()->create([
                'customer_id' => $reseller->getKey(),
                'amount' => $amount,
                'method' => $method,
                'account_details' => $accountDetails,
                'status' => ResellerPayoutRequest::STATUS_REQUESTED,
            ]);

            // The voucher the person who pays the resellers pays from (owner request 2026-11-20).
            app(ResellerPayoutService::class)->openVoucher($request);

            return $request;
        }));
    }

    /**
     * `spent` is what staff took from the earnings to pay zero-condition orders
     * (ResellerOwnCourierService::payFromBalance(), less what a cancelled order gave back).
     *
     * `pending` and `earned` are the reseller's own profit; a team leader's share is in the `team_` figures. Both can
     * be withdrawn, so `available` holds the two together (never what is on hold).
     *
     * @return array{pending: float, earned: float, withdrawn: float, in_process: float, spent: float, available: float, team_pending: float, team_earned: float, team_held: float}
     */
    public function balances(Customer $reseller): array
    {
        $commissions = ResellerCommission::withoutGlobalScopes()
            ->where('company_id', $reseller->company_id)
            ->where('customer_id', $reseller->getKey());

        $payouts = ResellerPayoutRequest::withoutGlobalScopes()
            ->where('company_id', $reseller->company_id)
            ->where('customer_id', $reseller->getKey());

        $pending = (float) (clone $commissions)->where('status', ResellerCommission::STATUS_PENDING)->sum('amount');
        $earned = (float) (clone $commissions)->where('status', ResellerCommission::STATUS_PAYABLE)->sum('amount');
        $withdrawn = (float) (clone $payouts)->where('status', ResellerPayoutRequest::STATUS_PAID)->sum('amount');
        $inProcess = (float) (clone $payouts)
            ->whereIn('status', [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED])
            ->sum('amount');

        $spent = (float) ResellerBalanceVoucher::withoutGlobalScopes()
            ->where('company_id', $reseller->company_id)
            ->where('customer_id', $reseller->getKey())
            ->selectRaw('COALESCE(SUM(from_earnings - earnings_returned), 0) as total')
            ->value('total');

        $team = app(ResellerTeamService::class)->balances($reseller);

        return [
            'pending' => round($pending, 2),
            'earned' => round($earned, 2),
            'withdrawn' => round($withdrawn, 2),
            'in_process' => round($inProcess, 2),
            'spent' => round($spent, 2),
            // Can go below zero if a delivered order is later returned
            // after its commission was withdrawn -- future earnings then
            // cover it before anything more can be withdrawn.
            'available' => round($earned + $team['earned'] - $withdrawn - $inProcess - $spent, 2),
            'team_pending' => $team['pending'],
            'team_earned' => $team['earned'],
            'team_held' => $team['held'],
        ];
    }
}
