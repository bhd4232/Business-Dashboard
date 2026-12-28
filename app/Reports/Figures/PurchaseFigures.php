<?php

namespace App\Reports\Figures;

use App\Ims\Warehouse\ImportAlerts;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shipment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The purchases a report needs: those dated in the chosen period (every status) and those still open right now
 * whatever their date, each with its stage, pieces, cost, expected sale value and arrival.
 *
 * Every value is added once per purchase (a purchase can have several shipments, which carry no goods lines,
 * so nothing is ever added once per shipment). Company and Trash scopes come from the models.
 */
class PurchaseFigures
{
    public const STAGE_DRAFT = 'draft';

    public const STAGE_IN_CHINA = 'in_china';

    public const STAGE_ON_THE_WAY = 'on_the_way';

    public const STAGE_RECEIVED = 'received';

    public const STAGE_CANCELLED = 'cancelled';

    /** Bought in China and not shipped yet. Every other open step is on the way. */
    public const IN_CHINA_STATUSES = [
        Purchase::STATUS_CHINA_PURCHASED,
        Purchase::STATUS_FACTORY_PICKUP,
    ];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $period = null;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $open = null;

    public function __construct(
        private readonly CarbonInterface $from,
        private readonly CarbonInterface $to,
    ) {}

    public static function stageOf(?string $status): string
    {
        return match (true) {
            $status === Purchase::STATUS_RECEIVED => self::STAGE_RECEIVED,
            $status === Purchase::STATUS_CANCELLED => self::STAGE_CANCELLED,
            in_array($status, self::IN_CHINA_STATUSES, true) => self::STAGE_IN_CHINA,
            in_array($status, Purchase::ALL_OPEN_FLOW_STATUSES, true) => self::STAGE_ON_THE_WAY,
            default => self::STAGE_DRAFT,
        };
    }

    /** @return array<string, string> stage => name, in the order goods travel */
    public static function stageLabels(): array
    {
        return [
            self::STAGE_DRAFT => __('Draft'),
            self::STAGE_IN_CHINA => __('In China'),
            self::STAGE_ON_THE_WAY => __('On The Way'),
            self::STAGE_RECEIVED => __('Received'),
            self::STAGE_CANCELLED => __('Cancelled'),
        ];
    }

    /** @return array<int, array<string, mixed>> purchases dated in the period, every status */
    public function period(): array
    {
        return $this->period ??= $this->load(
            Purchase::query()
                ->whereDate('purchase_date', '>=', $this->from->toDateString())
                ->whereDate('purchase_date', '<=', $this->to->toDateString()),
        );
    }

    /** @return array<int, array<string, mixed>> the period without cancelled purchases */
    public function listed(): array
    {
        return $this->withoutStages($this->period(), [self::STAGE_CANCELLED]);
    }

    /** @return array<int, array<string, mixed>> received or still coming, bought in the period */
    public function bought(): array
    {
        return $this->withoutStages($this->period(), [self::STAGE_DRAFT, self::STAGE_CANCELLED]);
    }

    /**
     * Bought and not received yet, whatever the purchase date ("what is coming" is a question about now).
     *
     * @return array<int, array<string, mixed>>
     */
    public function open(?string $stage = null): array
    {
        $this->open ??= $this->load(
            Purchase::query()->whereIn('status', Purchase::ALL_OPEN_FLOW_STATUSES),
        );

        return $stage === null
            ? $this->open
            : array_values(array_filter($this->open, fn (array $row): bool => $row['stage'] === $stage));
    }

    /**
     * The purchases behind one view of the report.
     *
     * @return array<int, array<string, mixed>>
     */
    public function view(?string $view): array
    {
        return match ($view) {
            'open' => $this->open(),
            'pending' => $this->open(self::STAGE_IN_CHINA),
            'on_way' => $this->open(self::STAGE_ON_THE_WAY),
            'received', 'draft', 'cancelled' => array_values(array_filter(
                $this->period(),
                fn (array $row): bool => $row['stage'] === $view,
            )),
            default => $this->listed(),
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $purchases
     * @return array{count: int, pieces: int, cost: float, sale: float, profit: float, paid: float, due: float, unpriced: int}
     */
    public static function totals(array $purchases): array
    {
        $rows = collect($purchases);

        return [
            'count' => $rows->count(),
            'pieces' => (int) $rows->sum('pieces'),
            'cost' => round((float) $rows->sum('total'), 2),
            'sale' => round((float) $rows->sum('sale_value'), 2),
            'profit' => round((float) $rows->sum('profit'), 2),
            'paid' => round((float) $rows->sum('paid'), 2),
            'due' => round((float) $rows->sum('due'), 2),
            // Products with no selling price, counted once: their expected sale value is missing.
            'unpriced' => $rows->pluck('unpriced')->flatten()->unique()->count(),
        ];
    }

    /**
     * The period by stage (cancelled purchases are not value, so they are left out).
     *
     * @return array<int, array<string, mixed>>
     */
    public function byStage(): array
    {
        $rows = [];

        foreach (self::stageLabels() as $stage => $label) {
            if ($stage === self::STAGE_CANCELLED) {
                continue;
            }

            $purchases = array_values(array_filter($this->period(), fn (array $row): bool => $row['stage'] === $stage));
            $totals = self::totals($purchases);
            $hasSaleValue = $stage !== self::STAGE_DRAFT && $totals['count'] > 0;

            $rows[] = [
                'stage' => $stage,
                'name' => $label,
                'count' => $totals['count'],
                'pieces' => $totals['pieces'],
                'cost' => $totals['cost'],
                'sale' => $hasSaleValue ? $totals['sale'] : null,
                'profit' => $hasSaleValue ? $totals['profit'] : null,
            ];
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> biggest value first */
    public function bySupplier(): array
    {
        return collect($this->listed())
            ->groupBy('supplier_id')
            ->map(function (Collection $purchases): array {
                $totals = self::totals($purchases->all());

                return [
                    'name' => $purchases->first()['supplier'] ?? __('No supplier'),
                    'count' => $totals['count'],
                    'pieces' => $totals['pieces'],
                    'cost' => $totals['cost'],
                    'paid' => $totals['paid'],
                    'due' => $totals['due'],
                ];
            })
            ->sortByDesc('cost')
            ->values()
            ->all();
    }

    /**
     * The products bought in the period (received or coming), most pieces first. "cost" is the goods'
     * own price (without import costs), "sale" is what the sellable pieces would fetch today.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topProducts(int $limit = 15): array
    {
        return collect($this->bought())
            ->flatMap(fn (array $purchase): array => $purchase['lines'])
            ->groupBy('product_id')
            ->map(fn (Collection $lines): array => [
                'product_id' => $lines->first()['product_id'],
                'name' => $lines->first()['name'],
                'quantity' => (int) $lines->sum('quantity'),
                'cost' => round((float) $lines->sum('cost'), 2),
                'sale' => round((float) $lines->sum('sale'), 2),
            ])
            ->sortByDesc('quantity')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Value of the period's purchases (cancelled left out) by day, or by month over a long period.
     *
     * @return array{step: 'day'|'month', points: array<string, float>}
     */
    public function trend(): array
    {
        $step = $this->from->diffInDays($this->to) > 62 ? 'month' : 'day';
        $key = fn (string $date): string => $step === 'month' ? substr($date, 0, 7) : $date;
        $points = [];

        for ($day = $this->from->copy()->startOfDay(); $day->lte($this->to); $day = $day->addDay()) {
            $points[$key($day->toDateString())] ??= 0.0;
        }

        foreach ($this->listed() as $purchase) {
            $bucket = $key((string) $purchase['date']?->toDateString());

            if (isset($points[$bucket])) {
                $points[$bucket] = round($points[$bucket] + $purchase['total'], 2);
            }
        }

        return ['step' => $step, 'points' => $points];
    }

    /**
     * @param  array<int, array<string, mixed>>  $purchases
     * @param  array<string>  $stages
     * @return array<int, array<string, mixed>>
     */
    private function withoutStages(array $purchases, array $stages): array
    {
        return array_values(array_filter($purchases, fn (array $row): bool => ! in_array($row['stage'], $stages, true)));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function load(Builder $query): array
    {
        return $query
            ->with([
                'supplier',
                'warehouse',
                'items.product',
                'shipments',
                'lcFile',
                'statusTransitions' => fn ($transitions) => $transitions->where('to_status', Purchase::STATUS_RECEIVED),
            ])
            ->orderBy('purchase_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Purchase $purchase): array => $this->row($purchase))
            ->all();
    }

    /** @return array<string, mixed> */
    private function row(Purchase $purchase): array
    {
        $stage = self::stageOf($purchase->status);
        // A draft is not ordered and a cancelled purchase brings nothing: no sale value to expect.
        $expectsSale = ! in_array($stage, [self::STAGE_DRAFT, self::STAGE_CANCELLED], true);
        $unpriced = [];

        $lines = $purchase->items->map(function (PurchaseItem $item) use (&$unpriced): array {
            $price = (float) ($item->product?->selling_price ?? 0);
            $sellable = $item->sellableQuantity();

            if ($price <= 0 && $sellable > 0) {
                $unpriced[] = (int) $item->product_id;
            }

            return [
                'product_id' => (int) $item->product_id,
                'name' => $item->product?->name ?? __('Deleted product'),
                'quantity' => (int) $item->quantity,
                'cost' => (float) $item->subtotal,
                'sale' => round($sellable * $price, 2),
            ];
        })->values()->all();

        $total = round((float) $purchase->total_amount, 2);
        $sale = round((float) collect($lines)->sum('sale'), 2);
        $isOpen = in_array($stage, [self::STAGE_IN_CHINA, self::STAGE_ON_THE_WAY], true);

        $costs = [];

        foreach (array_keys(Purchase::CHINA_TO_BD_COST_FIELDS) as $field) {
            $costs[$field] = (float) $purchase->{$field};
        }

        return [
            'id' => (int) $purchase->getKey(),
            'date' => $purchase->purchase_date,
            'number' => $purchase->purchase_number,
            'supplier_id' => $purchase->supplier_id,
            'supplier' => $purchase->supplier?->name,
            'warehouse' => $purchase->warehouse?->name,
            'status' => (string) $purchase->status,
            'stage' => $stage,
            'transport_mode' => $purchase->transport_mode,
            'tracking' => $this->tracking($purchase),
            'expected_arrival' => $isOpen ? $this->expectedArrival($purchase) : null,
            'received_date' => $stage === self::STAGE_RECEIVED ? $this->receivedDate($purchase) : null,
            'pieces' => $purchase->totalQuantity(),
            'costs' => $costs,
            'china_to_bd' => $purchase->chinaToBdCostTotal(),
            'custom_costs' => collect($purchase->custom_costs ?? [])
                ->filter(fn (array $cost): bool => filled($cost['label'] ?? null))
                ->groupBy('label')
                ->map(fn (Collection $group): float => (float) $group->sum(fn (array $cost): float => (float) ($cost['amount'] ?? 0)))
                ->all(),
            'landed_total' => $purchase->landedCostTotal(),
            'total' => $total,
            'sale_value' => $expectsSale ? $sale : null,
            'profit' => $expectsSale ? round($sale - $total, 2) : null,
            'paid' => (float) $purchase->paid_amount,
            'due' => (float) $purchase->due_amount,
            'unpriced' => $expectsSale ? $unpriced : [],
            'lines' => $lines,
        ];
    }

    /** Each shipment's tracking number with its carrier, e.g. "COSU123 (COSCO)". */
    private function tracking(Purchase $purchase): ?string
    {
        $tracking = $purchase->shipments
            ->filter(fn (Shipment $shipment): bool => $shipment->status !== 'cancelled')
            ->map(function (Shipment $shipment): string {
                $number = (string) $shipment->tracking_number;
                $carrier = (string) $shipment->carrier;

                return match (true) {
                    $number !== '' && $carrier !== '' => "{$number} ({$carrier})",
                    default => $number !== '' ? $number : $carrier,
                };
            })
            ->filter()
            ->implode(', ');

        return $tracking === '' ? null : $tracking;
    }

    /** The same ETA the warehouse screens use: the earliest open shipment's, else the LC file's. */
    private function expectedArrival(Purchase $purchase): ?CarbonInterface
    {
        $eta = ImportAlerts::for($purchase)['eta'];

        return $eta === null ? null : Carbon::parse($eta);
    }

    /** When the purchase was marked received, else when its shipment arrived; blank when neither is recorded. */
    private function receivedDate(Purchase $purchase): ?CarbonInterface
    {
        return $purchase->statusTransitions->map(fn ($transition) => $transition->happenedAt())->max()
            ?? $purchase->shipments->max('received_at');
    }
}
