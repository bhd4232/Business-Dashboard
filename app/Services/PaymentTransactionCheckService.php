<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\StorefrontPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One transaction ID written on more than one payment (owner request 2026-12-25): somebody may be using the same money
 * twice, or two orders may really have been paid together. So it is a warning to the person who checks the payment,
 * never a refusal. Capital letters and spaces do not matter, and a rejected payment does not count.
 */
class PaymentTransactionCheckService
{
    /** Shorter than this is not a transaction ID ("cash", "-", "n/a" are typed in the same box). */
    private const MIN_LENGTH = 6;

    /** The ID as it is compared, or null when what was typed is not one. */
    public static function normalize(?string $transactionId): ?string
    {
        $id = mb_strtoupper((string) preg_replace('/\s+/u', '', (string) $transactionId));

        return mb_strlen($id) >= self::MIN_LENGTH && preg_match('/\d/', $id) === 1 ? $id : null;
    }

    /**
     * The other payments of the same company with the same transaction ID, for each of $payments that has any.
     *
     * @param  iterable<StorefrontPayment>  $payments
     * @return array<int, Collection<int, StorefrontPayment>> keyed by payment id
     */
    public function othersOf(iterable $payments): array
    {
        $ids = [];

        foreach ($payments as $payment) {
            if ($payment->status !== StorefrontPayment::STATUS_FAILED && ($id = self::normalize($payment->transaction_id)) !== null) {
                $ids[$payment->getKey()] = [(int) $payment->company_id, $id];
            }
        }

        if ($ids === []) {
            return [];
        }

        $found = $this->query(array_values(array_unique(array_column($ids, 1))))
            ->whereIn('company_id', array_unique(array_column($ids, 0)))
            ->with(['order' => fn ($query) => $query->withoutGlobalScopes()->select(['id', 'company_id', 'order_number', 'status', 'deleted_at'])])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (StorefrontPayment $payment): string => $payment->company_id.'|'.self::normalize($payment->transaction_id));
        $others = [];

        foreach ($ids as $paymentId => [$companyId, $id]) {
            $same = $found->get($companyId.'|'.$id, collect())->reject(fn (StorefrontPayment $payment): bool => (int) $payment->getKey() === $paymentId)->values();

            if ($same->isNotEmpty()) {
                $others[$paymentId] = $same;
            }
        }

        return $others;
    }

    /** The warning for the person who checks $payment, or null when its transaction ID is only here. */
    public function warning(StorefrontPayment $payment): ?string
    {
        return $this->warningFor($payment, $this->othersOf([$payment])[$payment->getKey()] ?? null);
    }

    /** @param  Collection<int, StorefrontPayment>|null  $others */
    public function warningFor(StorefrontPayment $payment, ?Collection $others): ?string
    {
        return ($orders = $this->ordersOf($payment, $others)) === null ? null : __('The transaction ID :transaction is also on: :orders. Check that the money really came in for each one.', [
            'transaction' => trim((string) $payment->transaction_id),
            'orders' => $orders,
        ]);
    }

    /**
     * Where else the transaction ID is, in a few words for a list: "ORD-12, ORD-15 (cancelled)".
     *
     * @param  Collection<int, StorefrontPayment>|null  $others
     */
    public function ordersOf(StorefrontPayment $payment, ?Collection $others): ?string
    {
        if ($others === null || $others->isEmpty()) {
            return null;
        }

        return $others->map(fn (StorefrontPayment $other): string => match (true) {
            $other->order === null => __('a payment without an order'),
            (int) $other->order_id === (int) $payment->order_id => __('another payment of this order'),
            // The money of a cancelled order may rightly pay the new one, so say that it is cancelled.
            $other->order->status === Order::STATUS_CANCELLED => __(':order (cancelled)', ['order' => $other->order->order_number]),
            default => (string) $other->order->order_number,
        })->unique()->implode(', ');
    }

    /** The warnings for an order's page: one line per payment of the order whose transaction ID is used elsewhere too. */
    public function orderWarnings(Order $order): array
    {
        $payments = $order->storefrontPayments;
        $others = $this->othersOf($payments);

        return $payments
            ->map(fn (StorefrontPayment $payment): ?string => $this->warningFor($payment, $others[$payment->getKey()] ?? null))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The order of this reseller that already carries $transactionId, to tell them while they type it. Only their own
     * orders are named; the store sees the rest.
     */
    public function resellerOrderUsing(Customer $reseller, ?string $transactionId, ?Order $except = null): ?Order
    {
        $id = self::normalize($transactionId);

        return $id === null ? null : $this->query([$id])
            ->where('company_id', $reseller->company_id)
            ->when($except !== null, fn (Builder $payment) => $payment->where('order_id', '!=', $except->getKey()))
            ->whereHas('order', fn (Builder $order) => $order->withoutGlobalScopes()->withoutTrashed()->where('reseller_customer_id', $reseller->getKey()))
            ->with(['order' => fn ($order) => $order->withoutGlobalScopes()])
            ->latest('id')
            ->first()
            ?->order;
    }

    /** Only the payments whose transaction ID is on another payment too (the filter of the Payments list). */
    public function onlyRepeated(Builder $query): Builder
    {
        $id = self::sql();
        $repeated = StorefrontPayment::query()
            ->where('status', '!=', StorefrontPayment::STATUS_FAILED)
            ->whereRaw("LENGTH({$id}) >= ?", [self::MIN_LENGTH])
            ->groupBy(DB::raw($id))
            ->havingRaw('COUNT(*) > 1')
            ->toBase()
            ->selectRaw("{$id} as trx")
            ->pluck('trx')
            ->filter(fn (?string $trx): bool => self::normalize($trx) !== null)
            ->values()
            ->all();

        return $query->where('status', '!=', StorefrontPayment::STATUS_FAILED)->whereIn(DB::raw($id), $repeated);
    }

    /** @param  list<string>  $ids  normalized transaction IDs */
    protected function query(array $ids): Builder
    {
        return StorefrontPayment::withoutGlobalScopes()
            ->where('status', '!=', StorefrontPayment::STATUS_FAILED)
            ->whereIn(DB::raw(self::sql()), $ids);
    }

    /** normalize() in SQL (both MySQL and SQLite). */
    protected static function sql(): string
    {
        return "REPLACE(UPPER(COALESCE(transaction_id, '')), ' ', '')";
    }
}
