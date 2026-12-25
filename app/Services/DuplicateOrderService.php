<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StorefrontPayment;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The same order placed more than once (owner request 2026-12-25). Two things, kept apart on purpose:
 *
 * - othersOf() / ids() find orders that LOOK like duplicates, for the red mark in the order lists: the same buyer (the
 *   same customer record or the same name), the same day, and at least one product in common. A person decides; the
 *   mark goes when one of them is cancelled, when both are finished, or when somebody says they are separate.
 * - repeatOf() finds the order a checkout is about to place a SECOND time: the same phone, name, address, products and
 *   quantities, today. The checkout then answers with that order instead of making another one.
 */
class DuplicateOrderService
{
    /** An order that can still be stopped before it goes out. */
    public const OPEN = [Order::STATUS_DRAFT, Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING];

    /** An order that still stands, so another one like it is a second one. */
    public const LIVE = [...self::OPEN, Order::STATUS_COMPLETED];

    /** Never compared: history copied in from Nuport, and a dealer's delivery challans (many a day is normal). */
    public const NOT_COMPARED = [Order::SOURCE_NUPORT_IMPORT, Order::SOURCE_TRADE_CHALLAN];

    /** How far back the list of all possible duplicates looks. */
    public const WINDOW_DAYS = 60;

    /** Names that say nothing about who the buyer is. */
    protected const EMPTY_NAMES = ['woocommerce customer', 'customer', 'guest', 'walk-in', 'walk in', 'walk-in customer', 'walk in customer', 'cash customer'];

    public function __construct(protected StorefrontCheckoutPolicyService $policies) {}

    /**
     * For each of $orders that looks like a duplicate: the orders it looks like, oldest first.
     *
     * @param  iterable<Order>  $orders
     * @param  int|null  $resellerId  compare only this reseller's own orders (their portal never names anybody else's)
     * @return array<int, Collection<int, Order>> keyed by order id
     */
    public function othersOf(iterable $orders, ?int $resellerId = null): array
    {
        $orders = collect($orders)->filter(fn (Order $order): bool => in_array($order->status, self::OPEN, true)
            && ! in_array($order->source, self::NOT_COMPARED, true)
            && $order->order_date !== null)->values();

        if ($orders->isEmpty()) {
            return [];
        }

        $names = $orders->map(fn (Order $order): ?string => self::nameKey($order->customer_name))->filter()->unique()->values()->all();
        $candidates = $this->live($orders->pluck('company_id')->unique()->all(), $resellerId)
            ->whereIn('order_date', $this->days($orders->pluck('order_date')))
            ->where(fn (Builder $query) => $query
                ->whereIn('customer_id', $orders->pluck('customer_id')->filter()->unique()->all())
                ->when($names !== [], fn (Builder $q) => $q->orWhereIn(DB::raw(self::nameSql()), $names)))
            ->with(['customer' => fn ($query) => $query->withoutGlobalScopes()->select(['id', 'phone', 'customer_type'])])
            ->orderBy('id')
            ->get(['id', 'company_id', 'order_number', 'order_date', 'customer_id', 'customer_name', 'reseller_customer_id', 'status', 'created_at', 'duplicate_checked_at', 'duplicate_checked_by']);

        if ($candidates->count() < 2) {
            return [];
        }

        $items = $this->itemKeys($candidates->modelKeys());
        $byDay = $candidates->groupBy(fn (Order $order): string => $order->company_id.'|'.$order->order_date->toDateString());
        $others = [];

        foreach ($orders as $order) {
            // The row read above, so an order the list loaded with other columns is compared like the rest.
            $own = $candidates->firstWhere('id', $order->getKey());

            if ($own === null) {
                continue;
            }

            $same = $byDay->get($own->company_id.'|'.$own->order_date->toDateString(), collect())
                ->filter(fn (Order $other): bool => $other->getKey() !== $own->getKey()
                    && $this->sameBuyer($own, $other)
                    && array_intersect_key($items[$own->getKey()] ?? [], $items[$other->getKey()] ?? []) !== []
                    && ! $this->saidSeparate($own, $other))
                ->values();

            if ($same->isNotEmpty()) {
                $others[$own->getKey()] = $same;
            }
        }

        return $others;
    }

    /**
     * The words under the invoice number in a list: "Possible duplicate of ORD-12, ORD-15".
     *
     * @param  Collection<int, Order>|null  $others
     */
    public static function label(?Collection $others): ?string
    {
        return $others === null || $others->isEmpty()
            ? null
            : __('Possible duplicate of :orders', ['orders' => $others->pluck('order_number')->implode(', ')]);
    }

    /**
     * label() as the small red mark of a list; an order number is never broken over two lines.
     *
     * @param  Collection<int, Order>|null  $others
     */
    public static function mark(?Collection $others, string $class): string
    {
        if ($others === null || $others->isEmpty()) {
            return '';
        }

        $numbers = $others->map(fn (Order $order): string => '<span style="white-space:nowrap">'.e($order->order_number).'</span>')->implode(', ');

        return '<span class="'.e($class).'" data-duplicate-order>'.strtr(e(__('Possible duplicate of :orders')), [':orders' => $numbers]).'</span>';
    }

    /** @return Collection<int, Order> the orders $order looks like, oldest first */
    public function othersOfOne(Order $order, ?int $resellerId = null): Collection
    {
        return $this->othersOf([$order], $resellerId)[$order->getKey()] ?? collect();
    }

    /**
     * Every open order of the last two months that looks like a duplicate, for the tab above the list.
     *
     * @param  int|list<int>  $companyIds
     * @return list<int>
     */
    public function ids(int|array $companyIds, ?int $resellerId = null): array
    {
        $recent = fn (): Builder => $this->live((array) $companyIds, $resellerId)
            ->where('order_date', '>=', now()->subDays(self::WINDOW_DAYS)->toDateString());
        $open = "'".implode("','", self::OPEN)."'";
        $groups = fn (Builder $query, string $key): Collection => $query
            ->selectRaw("{$key} as buyer")
            ->groupBy('order_date', DB::raw($key))
            ->havingRaw('COUNT(*) > 1')
            ->havingRaw("SUM(CASE WHEN status IN ({$open}) THEN 1 ELSE 0 END) > 0")
            ->toBase()
            ->pluck('buyer')
            ->unique()
            ->values();
        $customers = $groups($recent()->whereNotNull('customer_id'), 'customer_id');
        $names = $groups($recent()->whereNotNull('customer_name'), self::nameSql())->filter(fn (?string $name): bool => self::nameKey($name) !== null);

        if ($customers->isEmpty() && $names->isEmpty()) {
            return [];
        }

        $orders = $recent()
            ->whereIn('status', self::OPEN)
            ->where(fn (Builder $query) => $query->whereIn('customer_id', $customers->all())->orWhereIn(DB::raw(self::nameSql()), $names->all()))
            ->get(['id', 'company_id', 'order_date', 'customer_id', 'customer_name', 'status', 'source']);

        return array_keys($this->othersOf($orders, $resellerId));
    }

    /**
     * Somebody looked: $order is a separate order. The mark goes from it and from the orders it looked like, and
     * comes back only when yet another one is placed.
     */
    public function markSeparate(Order $order, ?int $userId = null): void
    {
        // Straight to the row: nothing about the order itself changes, so nothing that follows a change should run.
        Order::withoutGlobalScopes()->whereKey($order->getKey())->toBase()->update([
            'duplicate_checked_at' => now(),
            'duplicate_checked_by' => $userId,
        ]);
        $order->refresh();
        app(AuditLogService::class)->record('order_marked_not_duplicate', $order);
    }

    /**
     * The order a checkout would now place a second time, or null. Everything the buyer typed is the same, so handing
     * it back tells nobody anything new. A payment sent with a different transaction ID is new money, and another
     * coupon is another price: those go through as their own order (and are marked in the list). Only an order of the
     * same checkout ($source, and $siteId for the website it was placed on) is handed back, as its own thank-you page
     * has to be able to show it.
     *
     * @param  array{name: string, phone: string, address: string, payment_method?: ?string, trx_id?: ?string, coupon_code?: ?string}  $data
     * @param  iterable<array{product_id: int, variant_id: ?int, quantity: int}>  $lines
     */
    public function repeatOf(int $companyId, string $source, array $data, iterable $lines, ?int $resellerId = null, ?int $siteId = null): ?Order
    {
        $phones = array_filter($this->policies->phoneVariants((string) $data['phone']));
        $wanted = $this->quantities($lines);

        if ($phones === [] || $wanted === []) {
            return null;
        }

        $transaction = PaymentTransactionCheckService::normalize($data['trx_id'] ?? null);

        return $this->live([$companyId])
            ->whereIn('status', self::OPEN)
            ->whereIn('order_date', $this->days([now()]))
            ->where('source', $source)
            ->where('storefront_setting_id', $siteId)
            ->where('reseller_customer_id', $resellerId)
            ->whereHas('customer', fn (Builder $customer) => $customer->withoutGlobalScopes()->where('company_id', $companyId)->whereIn('phone', $phones))
            ->with(['customer' => fn ($query) => $query->withoutGlobalScopes(), 'items', 'storefrontPayments'])
            ->latest('id')
            ->get()
            ->first(fn (Order $order): bool => self::text($order->deliveryName()) === self::text($data['name'])
                && in_array(self::text($data['address']), $this->addresses($order), true)
                && self::text($order->coupon_code) === self::text($data['coupon_code'] ?? null)
                && $this->quantities($order->items->map(fn (OrderItem $item): array => [
                    'product_id' => (int) $item->product_id,
                    'variant_id' => $item->product_variant_id,
                    'quantity' => (int) $item->quantity,
                ])) === $wanted
                && (blank($data['trx_id'] ?? null) || $order->storefrontPayments->contains(fn (StorefrontPayment $payment): bool => $payment->status !== StorefrontPayment::STATUS_FAILED
                    && self::text($payment->transaction_id) !== ''
                    && ($transaction !== null
                        ? PaymentTransactionCheckService::normalize($payment->transaction_id) === $transaction
                        : self::text($payment->transaction_id) === self::text($data['trx_id'])))));
    }

    /**
     * Runs $place while no other order for this phone number is being placed, so of two clicks at the same moment the
     * second one sees the first one's order.
     *
     * @template T
     *
     * @param  Closure(): T  $place
     * @return T
     *
     * @throws ValidationException when the other one does not finish in time
     */
    public function onePerPhone(int $companyId, string $phone, Closure $place): mixed
    {
        $lock = Cache::lock('storefront-order:'.$companyId.':'.sha1($this->policies->phoneVariants($phone)[0]), 30);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['checkout' => __('Your order is already being placed. Wait a moment before you try again.')]);
        }

        try {
            return $place();
        } finally {
            $lock->release();
        }
    }

    /** What the buyer wrote the second time is not lost: it is added to the order they already have. */
    public function keepNote(Order $order, ?string $note): void
    {
        $note = trim((string) $note);

        if ($note !== '' && ! str_contains((string) $order->note, $note)) {
            $order->update(['note' => trim($order->note."\nCustomer note: ".$note)]);
        }
    }

    /**
     * An order this reseller already placed today for the same phone number with one of the same products: their portal
     * asks before it makes another.
     *
     * @param  iterable<array{product_id?: mixed, variant_id?: mixed}>  $lines
     */
    public function resellerOrderToday(Customer $reseller, string $phone, iterable $lines): ?Order
    {
        $phones = array_filter($this->policies->phoneVariants($phone));
        $wanted = $this->quantities(collect($lines)
            ->filter(fn ($line): bool => is_array($line) && (int) ($line['product_id'] ?? 0) > 0)
            ->map(fn (array $line): array => ['product_id' => $line['product_id'], 'variant_id' => $line['variant_id'] ?? null, 'quantity' => 1]));

        if ($phones === [] || $wanted === []) {
            return null;
        }

        return $this->live([(int) $reseller->company_id], (int) $reseller->getKey())
            ->whereIn('order_date', $this->days([now()]))
            ->whereHas('customer', fn (Builder $customer) => $customer->withoutGlobalScopes()->whereIn('phone', $phones))
            ->with(['items' => fn ($items) => $items->withoutGlobalScopes()])
            ->latest('id')
            ->get()
            ->first(fn (Order $order): bool => array_intersect_key($wanted, $this->quantities($order->items->map(fn (OrderItem $item): array => [
                'product_id' => $item->product_id,
                'variant_id' => $item->product_variant_id,
                'quantity' => 1,
            ]))) !== []);
    }

    // ------------------------------------------------------------------ internals

    /** @param  list<int>  $companyIds */
    protected function live(array $companyIds, ?int $resellerId = null): Builder
    {
        return Order::withoutGlobalScopes()
            ->withoutTrashed()
            ->whereIn('company_id', $companyIds)
            ->whereIn('status', self::LIVE)
            ->where(fn (Builder $query) => $query->whereNull('source')->orWhereNotIn('source', self::NOT_COMPARED))
            ->when($resellerId !== null, fn (Builder $query) => $query->where('reseller_customer_id', $resellerId));
    }

    protected function sameBuyer(Order $a, Order $b): bool
    {
        // A counter's one "walk-in" record stands for many people.
        $oneForMany = $a->customer?->customer_type === 'walk_in' && blank($a->customer->phone);

        if ($a->customer_id !== null && (int) $a->customer_id === (int) $b->customer_id && ! $oneForMany) {
            return true;
        }

        $name = self::nameKey($a->customer_name);

        return $name !== null && $name === self::nameKey($b->customer_name) && ! $oneForMany;
    }

    /**
     * Somebody said so for one of the two after the later one was placed. A reseller (no staff user on the check) can
     * say it only about two of their own orders: another reseller's order of the same buyer is not theirs to judge.
     */
    protected function saidSeparate(Order $a, Order $b): bool
    {
        $placed = collect([$a->created_at, $b->created_at])->filter()->max();
        $sameSeller = $a->reseller_customer_id === $b->reseller_customer_id;

        return collect([$a, $b])->contains(fn (Order $order): bool => $order->duplicate_checked_at !== null
            && ($placed === null || $order->duplicate_checked_at->gte($placed))
            && ($sameSeller || $order->duplicate_checked_by !== null));
    }

    /**
     * @param  list<int>  $orderIds
     * @return array<int, array<string, true>> the products of each order, as "product:variation"
     */
    protected function itemKeys(array $orderIds): array
    {
        $keys = [];

        foreach (OrderItem::withoutGlobalScopes()->whereIn('order_id', $orderIds)->toBase()->get(['order_id', 'product_id', 'product_variant_id']) as $row) {
            $keys[$row->order_id][$row->product_id.':'.$row->product_variant_id] = true;
        }

        return $keys;
    }

    /**
     * @param  iterable<array{product_id: mixed, variant_id?: mixed, quantity: mixed}>  $lines
     * @return array<string, int> pieces per "product:variation"
     */
    protected function quantities(iterable $lines): array
    {
        $pieces = [];

        foreach ($lines as $line) {
            $key = (int) $line['product_id'].':'.((int) ($line['variant_id'] ?? 0) ?: '');
            $pieces[$key] = ($pieces[$key] ?? 0) + (int) $line['quantity'];
        }

        ksort($pieces);

        return $pieces;
    }

    /** @return list<string> the address on the order and, as a customer's record changes later, the one written in its note */
    protected function addresses(Order $order): array
    {
        preg_match('/^Delivery address: (.+)$/m', (string) $order->note, $noted);

        return array_values(array_filter(array_unique([self::text($order->deliveryAddress()), self::text($noted[1] ?? null)])));
    }

    /**
     * The sale dates as the database holds them: a DATE on MySQL, a text with a time on SQLite.
     *
     * @return list<string>
     */
    protected function days(iterable $dates): array
    {
        return collect($dates)
            ->map(fn ($date): string => Carbon::parse($date)->toDateString())
            ->unique()
            ->flatMap(fn (string $day): array => [$day, $day.' 00:00:00'])
            ->values()
            ->all();
    }

    protected static function text(?string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));
    }

    /** The buyer's name as it is compared, or null when it says nothing about who they are. */
    protected static function nameKey(?string $name): ?string
    {
        $key = mb_strtolower(trim((string) $name));

        return mb_strlen($key) < 3 || in_array($key, self::EMPTY_NAMES, true) ? null : $key;
    }

    /** nameKey() in SQL (both MySQL and SQLite). */
    protected static function nameSql(): string
    {
        return 'LOWER(TRIM(customer_name))';
    }
}
