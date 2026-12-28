<?php

namespace App\Ims\Quotations;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Quotation;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the CEO sees of quotations in the Executive Command Center
 * (docs/mobile-app/CEO-QUOTATIONS-PLAN.md §5). Reads only: making and
 * changing quotations belongs to the staff quotation service.
 *
 * Every figure comes from the ERP's own quotation fields:
 * waiting = draft / sent, became a sale = converted_order_id set (the ERP's
 * "Convert to order"), lost = rejected / expired. "Sold from quotations" is
 * the total of the linked orders that are not cancelled. Each company is read
 * under its own CompanyContext, never across companies.
 */
class CeoQuotationFigures
{
    public const WAITING = ['draft', 'sent'];

    public const LOST = ['rejected', 'expired'];

    public const LIST_LIMIT = 60;

    public function __construct(protected CompanyContext $context) {}

    /**
     * The small block on the CEO home card: open quotations now, and this
     * month's count and sold amount, over every company the person may open.
     *
     * @param  Collection<int, Company>  $companies
     * @return array{open_count: int, month_count: int, month_won_count: int, month_won_amount: string, currency: string}
     */
    public function homeBlock(Collection $companies): array
    {
        $from = LocalTime::now()->startOfMonth();
        $to = LocalTime::now()->endOfDay();
        $open = 0;
        $count = 0;
        $wonCount = 0;
        /** @var array<string, float> $won currency => sold, never added across currencies */
        $won = [];

        foreach ($companies as $company) {
            $currency = strtoupper((string) ($company->currency ?: 'BDT'));
            $this->context->within($company, function () use ($from, $to, $currency, &$open, &$count, &$wonCount, &$won): void {
                $open += Quotation::query()->whereIn('status', self::WAITING)->whereNull('converted_order_id')->count();
                $inDays = Quotation::query()->whereBetween('created_at', [$from, $to]);
                $count += (clone $inDays)->count();
                $wonCount += (clone $inDays)->whereNotNull('converted_order_id')->count();
                $won[$currency] = ($won[$currency] ?? 0.0) + $this->soldAmount(clone $inDays);
            });
        }

        // The card shows one amount: the home currency (BDT) when any company uses it.
        $currency = array_key_exists('BDT', $won) || $won === [] ? 'BDT' : (string) array_key_first($won);

        return [
            'open_count' => $open,
            'month_count' => $count,
            'month_won_count' => $wonCount,
            'month_won_amount' => $this->money($won[$currency] ?? 0.0),
            'currency' => $currency,
        ];
    }

    /**
     * The CEO Quotations page for one company: totals for the days, the split
     * by status and by who made them, and the list.
     *
     * @return array<string, mixed>
     */
    public function summary(Company $company, CarbonInterface $from, CarbonInterface $to, string $status, string $search): array
    {
        return $this->context->within($company, function () use ($from, $to, $status, $search): array {
            $inDays = fn (): Builder => Quotation::query()->whereBetween('created_at', [$from, $to]);

            $count = $inDays()->count();
            $amount = (float) $inDays()->sum('total_amount');
            $waitingCount = $inDays()->whereIn('status', self::WAITING)->whereNull('converted_order_id')->count();
            $waitingAmount = (float) $inDays()->whereIn('status', self::WAITING)->whereNull('converted_order_id')->sum('total_amount');
            $acceptedCount = $inDays()->where('status', 'accepted')->whereNull('converted_order_id')->count();
            $wonCount = $inDays()->whereNotNull('converted_order_id')->count();
            $wonAmount = (float) $inDays()->whereNotNull('converted_order_id')->sum('total_amount');
            $lostCount = $inDays()->whereIn('status', self::LOST)->whereNull('converted_order_id')->count();
            $sold = $this->soldAmount($inDays());
            $answered = $wonCount + $lostCount;

            $byStaff = $inDays()
                ->selectRaw('created_by, COUNT(*) as aggregate_count, SUM(total_amount) as aggregate_amount, SUM(CASE WHEN converted_order_id IS NULL THEN 0 ELSE 1 END) as won_count')
                ->groupBy('created_by')
                ->orderByDesc('aggregate_amount')
                ->limit(6)
                ->get();
            // "How much sold where": retail (খুচরা) and wholesale (পাইকারি), as the quotation was priced.
            $byType = $inDays()
                ->selectRaw('price_type, COUNT(*) as aggregate_count, SUM(total_amount) as aggregate_amount, SUM(CASE WHEN converted_order_id IS NULL THEN 0 ELSE 1 END) as won_count')
                ->groupBy('price_type')
                ->get()
                ->keyBy(fn ($row): string => (string) ($row->price_type ?: 'retail'));
            $byPriceType = [];
            foreach (Quotation::PRICE_TYPES as $key => $label) {
                $row = $byType->get($key);
                $byPriceType[] = [
                    'key' => $key,
                    'label' => __($label),
                    'count' => (int) ($row->aggregate_count ?? 0),
                    'amount' => $this->money((float) ($row->aggregate_amount ?? 0)),
                    'won_count' => (int) ($row->won_count ?? 0),
                    'sold_amount' => $this->money($this->soldAmount($inDays()->where('price_type', $key))),
                ];
            }

            $names = User::query()->whereIn('id', $byStaff->pluck('created_by')->filter()->all())->pluck('name', 'id');

            $list = $inDays()
                ->with(['customer:id,name,phone', 'lead:id,name,phone', 'creator:id,name', 'convertedOrder:id,order_number,status,total_amount'])
                ->when($status === 'waiting', fn (Builder $q) => $q->whereIn('status', self::WAITING)->whereNull('converted_order_id'))
                ->when($status === 'accepted', fn (Builder $q) => $q->where('status', 'accepted')->whereNull('converted_order_id'))
                ->when($status === 'won', fn (Builder $q) => $q->whereNotNull('converted_order_id'))
                ->when($status === 'lost', fn (Builder $q) => $q->whereIn('status', self::LOST)->whereNull('converted_order_id'))
                ->when($search !== '', function (Builder $q) use ($search): void {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $q->where(fn (Builder $w) => $w
                        ->where('quotation_number', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('customer_phone', 'like', $like)
                        ->orWhere('referred_by', 'like', $like)
                        ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like))
                        ->orWhereHas('lead', fn (Builder $l) => $l->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
                })
                ->latest('created_at')
                ->latest('id')
                ->limit(self::LIST_LIMIT)
                ->get();

            return [
                'totals' => [
                    'count' => $count,
                    'amount' => $this->money($amount),
                    'waiting_count' => $waitingCount,
                    'waiting_amount' => $this->money($waitingAmount),
                    'accepted_count' => $acceptedCount,
                    'won_count' => $wonCount,
                    'won_amount' => $this->money($wonAmount),
                    'lost_count' => $lostCount,
                    'sold_amount' => $this->money($sold),
                    // Shown only once at least one quotation got an answer.
                    'win_percent' => $answered > 0 ? round($wonCount * 100 / $answered, 1) : null,
                ],
                'by_price_type' => $byPriceType,
                'by_staff' => $byStaff->map(fn ($row): array => [
                    'id' => $row->created_by ? (int) $row->created_by : null,
                    'name' => $row->created_by ? (string) ($names[$row->created_by] ?? __('Unknown')) : __('Unknown'),
                    'count' => (int) $row->aggregate_count,
                    'amount' => $this->money((float) $row->aggregate_amount),
                    'won_count' => (int) $row->won_count,
                ])->values()->all(),
                'items' => $list->map(fn (Quotation $q): array => $this->row($q))->values()->all(),
            ];
        });
    }

    /** Open quotations of one company right now (for the company chips). */
    public function openCount(Company $company): int
    {
        return $this->context->within($company, fn (): int => Quotation::query()
            ->whereIn('status', self::WAITING)->whereNull('converted_order_id')->count());
    }

    /** @return array<string, mixed> */
    public function detail(Quotation $quotation): array
    {
        $quotation->loadMissing(['customer', 'lead', 'creator:id,name', 'convertedOrder', 'items.product:id,name,sku']);

        return [
            ...$this->row($quotation),
            'email' => filled($quotation->customer_email) ? $quotation->customer_email : ($quotation->customer?->email ?? $quotation->lead?->email),
            'customer_company' => $quotation->customer_company,
            'customer_address' => $quotation->customer_address,
            'customer_source' => $quotation->customer_source,
            'customer_source_label' => $quotation->customer_source ? __(Customer::SOURCES[$quotation->customer_source] ?? $quotation->customer_source) : null,
            'required_by' => $quotation->required_by,
            'payment_terms' => $quotation->payment_terms,
            'delivery_terms' => $quotation->delivery_terms,
            'notes' => $quotation->notes,
            'sent_on' => LocalTime::date($quotation->sent_at),
            'discount' => $this->money((float) $quotation->discount_amount),
            'subtotal' => $this->money((float) $quotation->items->sum('subtotal')),
            'lines' => $quotation->items->map(fn ($item): array => [
                'id' => (int) $item->id,
                'product' => $item->product_id === null ? (string) $item->item_name : (string) ($item->product?->name ?? __('Deleted product')),
                'sku' => $item->product?->sku,
                'model' => $item->model,
                'unit' => $item->unit,
                'variant' => $item->variant_label,
                'quantity' => (int) $item->quantity,
                'unit_price' => $this->money((float) $item->unit_price),
                'subtotal' => $this->money((float) $item->subtotal),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function row(Quotation $q): array
    {
        $order = $q->convertedOrder;

        return [
            'id' => (int) $q->id,
            'number' => (string) $q->quotation_number,
            'status' => $this->stage($q),
            'status_label' => $this->stageLabel($q),
            'customer_name' => $q->recipientName(),
            'phone' => $q->recipientPhone(),
            'reference' => $q->referred_by,
            'price_type' => (string) ($q->price_type ?: 'retail'),
            'price_type_label' => __(Quotation::PRICE_TYPES[$q->price_type ?: 'retail'] ?? 'Retail'),
            'total' => $this->money((float) $q->total_amount),
            'created_at' => $q->created_at?->toIso8601String(),
            'created_on' => LocalTime::date($q->created_at),
            'valid_until' => LocalTime::date($q->valid_until),
            'created_by' => $q->creator?->name,
            'order' => $order ? [
                'id' => (int) $order->id,
                'number' => (string) $order->order_number,
                'status' => (string) $order->status,
                'total' => $this->money((float) $order->total_amount),
            ] : null,
        ];
    }

    /** "won" once it became an order; otherwise the ERP status. */
    public function stage(Quotation $q): string
    {
        return $q->converted_order_id ? 'won' : (string) $q->status;
    }

    public function stageLabel(Quotation $q): string
    {
        return $q->converted_order_id
            ? __('Became a sale')
            : __(Quotation::STATUSES[$q->status] ?? ucfirst((string) $q->status));
    }

    /** The total of the orders these quotations became, cancelled orders left out. */
    protected function soldAmount(Builder $quotations): float
    {
        $orderIds = $quotations->whereNotNull('converted_order_id')->pluck('converted_order_id')->all();

        if ($orderIds === []) {
            return 0.0;
        }

        return (float) Order::query()
            ->whereIn('id', $orderIds)
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->sum('total_amount');
    }

    protected function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
