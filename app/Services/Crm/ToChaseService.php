<?php

namespace App\Services\Crm;

use App\Models\ChaseMark;
use App\Models\Lead;
use App\Models\Order;
use App\Models\StorefrontCartRecord;
use App\Models\StorefrontPayment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * People who showed they wanted to buy and have not (owner answer O9,
 * 2026-10-19): carts left behind, checkouts that stopped at the payment, and
 * leads with no order. Worked out from the data each time; the only thing
 * stored is who has already been contacted. Anyone who ordered since is
 * left out. One row per phone number, whatever the sources.
 *
 * Offer taps are not a source: nothing records who tapped an offer, so there
 * is nobody to contact.
 */
class ToChaseService
{
    public const SOURCES = [
        'cart' => 'Cart left behind',
        'checkout' => 'Checkout not paid',
        'lead' => 'Lead with no order',
    ];

    public const DAY_CHOICES = [7, 14, 30];

    public function __construct(protected ContactSuppressionService $phones) {}

    /**
     * @param  list<string>|null  $sources  keys of self::SOURCES; null = all
     * @return Collection<int, array{phone:string,name:?string,sources:list<string>,last_at:Carbon,detail:?string,contacted_at:?Carbon}>
     */
    public function rows(int $days = 7, ?array $sources = null, bool $includeContacted = false, int $limit = 300): Collection
    {
        $since = now()->subDays($days);
        $sources = array_values(array_intersect($sources ?? array_keys(self::SOURCES), array_keys(self::SOURCES)));

        $found = collect();
        foreach ($sources as $source) {
            $found = $found->concat($this->signals($source, $since));
        }

        $rows = $this->build($found, $this->lastOrderTimes($since), $this->marks());

        // Contacted, and nothing new since: hidden unless asked for.
        return $rows
            ->reject(fn (array $row): bool => ! $includeContacted && $this->isContacted($row))
            ->take($limit)
            ->values();
    }

    /**
     * The lists the page shows, from one read of the data: everyone still to chase, the same for each source on
     * its own, and the people already contacted. A source's list is built from that source alone, so its time and
     * detail are that source's.
     *
     * @return array<string, Collection<string, array{phone:string,name:?string,sources:list<string>,last_at:Carbon,detail:?string,contacted_at:?Carbon}>> keyed by view, each keyed by phone
     */
    public function views(int $days = 7, int $limit = 2000): array
    {
        $since = now()->subDays($days);
        $ordered = $this->lastOrderTimes($since);
        $marks = $this->marks();

        $signals = [];
        foreach (array_keys(self::SOURCES) as $source) {
            $signals[$source] = $this->signals($source, $since);
        }

        $everyone = $this->build(collect($signals)->flatten(1), $ordered, $marks);
        $waiting = fn (Collection $rows): Collection => $rows
            ->reject(fn (array $row): bool => $this->isContacted($row))
            ->take($limit)
            ->keyBy('phone');

        return [
            'all' => $waiting($everyone),
            ...collect($signals)->map(fn (Collection $found): Collection => $waiting($this->build($found, $ordered, $marks)))->all(),
            'contacted' => $everyone->filter(fn (array $row): bool => $this->isContacted($row))->take($limit)->keyBy('phone'),
        ];
    }

    /** Contacted, and nothing new from them since. */
    protected function isContacted(array $row): bool
    {
        return $row['contacted_at'] !== null && $row['contacted_at']->greaterThanOrEqualTo($row['last_at']);
    }

    /** @return Collection<int, array{phone:string,name:?string,source:string,at:Carbon,detail:?string}> */
    protected function signals(string $source, Carbon $since): Collection
    {
        return match ($source) {
            'cart' => $this->carts($since),
            'checkout' => $this->checkouts($since),
            'lead' => $this->leads($since),
        };
    }

    /** @return Collection<string, Carbon|string> */
    protected function marks(): Collection
    {
        return ChaseMark::query()->pluck('contacted_at', 'phone');
    }

    /** One row per phone, newest sign of interest first, without anyone who ordered after it. */
    protected function build(Collection $found, array $ordered, Collection $marks): Collection
    {
        return $found
            ->groupBy('phone')
            ->map(function (Collection $group, string $phone) use ($marks): array {
                $latest = $group->sortByDesc('at')->first();

                return [
                    'phone' => $phone,
                    'name' => $group->pluck('name')->filter()->first(),
                    'sources' => $group->pluck('source')->unique()->values()->all(),
                    'last_at' => $latest['at'],
                    'detail' => $latest['detail'],
                    'contacted_at' => isset($marks[$phone]) ? Carbon::parse($marks[$phone]) : null,
                ];
            })
            // Ordered after the last sign of interest: no longer to chase.
            ->reject(fn (array $row): bool => isset($ordered[$row['phone']]) && $ordered[$row['phone']]->greaterThanOrEqualTo($row['last_at']))
            ->sortByDesc('last_at')
            ->values();
    }

    public function markContacted(string $phone, ?User $user = null): void
    {
        $phone = $this->phones->normalize($phone);
        if ($phone === '') {
            return;
        }

        ChaseMark::query()->updateOrCreate(['phone' => $phone], ['contacted_at' => now(), 'contacted_by' => $user?->getKey()]);
    }

    public function unmarkContacted(string $phone): void
    {
        ChaseMark::query()->where('phone', $this->phones->normalize($phone))->delete();
    }

    /** @return Collection<int, array{phone:string,name:?string,source:string,at:Carbon,detail:?string}> */
    protected function carts(Carbon $since): Collection
    {
        return StorefrontCartRecord::query()
            ->whereIn('status', [StorefrontCartRecord::STATUS_ACTIVE, StorefrontCartRecord::STATUS_CHECKOUT_STARTED, StorefrontCartRecord::STATUS_REMINDED])
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->where('last_activity_at', '>=', $since)
            ->get()
            ->map(fn (StorefrontCartRecord $cart): array => [
                'phone' => $this->phones->normalize((string) $cart->phone),
                'name' => $cart->customer_name,
                'source' => 'cart',
                'at' => $cart->last_activity_at,
                'detail' => __(':count items', ['count' => BanglaDigits::number($cart->itemCount())]).' · '.$this->money((float) $cart->subtotal),
            ])
            ->filter(fn (array $row): bool => $row['phone'] !== '');
    }

    protected function money(float $amount): string
    {
        return MoneyFormatter::screenCurrency($amount, app(CompanyContext::class)->company()?->currency ?: 'BDT');
    }

    /** A checkout that went to the payment page and was never paid. */
    protected function checkouts(Carbon $since): Collection
    {
        return StorefrontPayment::query()
            ->where('status', StorefrontPayment::STATUS_PENDING)
            ->whereNull('order_id')->whereNotNull('checkout_data')
            ->where('created_at', '>=', $since)
            ->get()
            ->map(function (StorefrontPayment $payment): array {
                $data = (array) $payment->checkout_data;

                return [
                    'phone' => $this->phones->normalize((string) ($data['phone'] ?? '')),
                    'name' => $data['name'] ?? null,
                    'source' => 'checkout',
                    'at' => $payment->created_at,
                    'detail' => __('Advance of :amount not paid', ['amount' => $this->money((float) $payment->amount)]),
                ];
            })
            ->filter(fn (array $row): bool => $row['phone'] !== '');
    }

    protected function leads(Carbon $since): Collection
    {
        return Lead::query()
            ->whereIn('status', ['new', 'contacted', 'quoted'])
            ->whereNull('converted_order_id')->whereNull('opted_out_at')
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->where('created_at', '>=', $since)
            ->get()
            ->map(fn (Lead $lead): array => [
                'phone' => $this->phones->normalize((string) $lead->phone),
                'name' => $lead->name,
                'source' => 'lead',
                'at' => $lead->created_at,
                'detail' => $lead->interest ? Str::limit($lead->interest, 80) : null,
            ])
            ->filter(fn (array $row): bool => $row['phone'] !== '');
    }

    /**
     * When each phone last ordered, from the day the window starts. An order
     * that was cancelled, returned or refunded does not count.
     *
     * @return array<string, Carbon>
     */
    protected function lastOrderTimes(Carbon $since): array
    {
        $times = [];
        Order::query()
            ->where('created_at', '>=', $since)
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED])
            ->with('customer:id,phone')
            ->get(['id', 'customer_id', 'created_at'])
            ->each(function (Order $order) use (&$times): void {
                $phone = $this->phones->normalize((string) $order->customer?->phone);
                if ($phone !== '' && (! isset($times[$phone]) || $order->created_at->greaterThan($times[$phone]))) {
                    $times[$phone] = $order->created_at;
                }
            });

        return $times;
    }
}
