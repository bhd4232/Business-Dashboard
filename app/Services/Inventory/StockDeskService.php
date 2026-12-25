<?php

namespace App\Services\Inventory;

use App\Models\Lead;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\LowStockAlertService;
use App\Services\StockMovementService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * The stock desk (Noor Solar move, step 1b part 2; the website's `src/lib/inventory.ts`): what the Noor staff did in
 * their app's "Stock" screen, on top of the ERP's own stock ledger. Nothing here keeps stock itself: each entry is one
 * `StockMovement`, so `StockMovementService` still checks it (a sale never takes the shelf below 0), keeps the product's
 * stock, the shared stock pools, the website webhook and the low-stock alert.
 *
 *   in     → `purchase`   goods came in (quantity)
 *   sale   → `sale`       sold over the counter (quantity, price, buyer, lead)
 *   return → `return`     a buyer brought goods back (quantity, price)
 *   adjust → `adjustment` the shelf was counted: the counted quantity, and why (required)
 *
 * Dates are the days of Dhaka (Asia/Dhaka), whatever the server's own time zone. Buying prices (profit, stock value,
 * goods-in lines) are only for people who may edit products (`inventory.update`), as SALES staff on the website did not
 * see them.
 */
class StockDeskService
{
    public const TIMEZONE = 'Asia/Dhaka';

    public const KIND_IN = 'in';

    public const KIND_SALE = 'sale';

    public const KIND_RETURN = 'return';

    public const KIND_ADJUST = 'adjust';

    /** Desk kind => ledger type. */
    public const KINDS = [
        self::KIND_IN => 'purchase',
        self::KIND_SALE => 'sale',
        self::KIND_RETURN => 'return',
        self::KIND_ADJUST => 'adjustment',
    ];

    public const KIND_LABELS = [
        self::KIND_IN => 'Goods in',
        self::KIND_SALE => 'Sale',
        self::KIND_RETURN => 'Return',
        self::KIND_ADJUST => 'Count correction',
    ];

    /** The ledger types the desk reads (the shared-pool pass-through rows and damage stay on the Stock Movements page). */
    public const LEDGER_TYPES = ['purchase', 'sale', 'return', 'adjustment'];

    public const MAX_QUANTITY = 1_000_000;

    public function __construct(protected StockMovementService $stock) {}

    /** Recording goods in and count corrections needs the right to add stock movements; a sale or a return the right to sell. */
    public function canRecord(User $user, string $kind): bool
    {
        return match ($kind) {
            self::KIND_SALE, self::KIND_RETURN => $user->hasPermission('inventory.sell') || $user->hasPermission('inventory.create'),
            self::KIND_IN, self::KIND_ADJUST => $user->hasPermission('inventory.create'),
            default => false,
        };
    }

    /** Profit, stock value and goods-in lines (buying prices): only for people who may edit products. */
    public function seesBuyingPrices(?User $user): bool
    {
        return $user !== null && $user->hasPermission('inventory.update');
    }

    /**
     * Records one desk entry. `$input`: `quantity` (in / sale / return), `counted` and `note` (adjust), and optional
     * `unit_price`, `customer_name`, `customer_phone`, `lead_id` (sale / return), `note`, `warehouse_id`.
     *
     * @param  array<string, mixed>  $input
     */
    public function record(Product $product, string $kind, array $input, User $by): StockMovement
    {
        if (! array_key_exists($kind, self::KINDS)) {
            throw ValidationException::withMessages(['kind' => __('Choose what happened to the stock.')]);
        }

        if (! $this->canRecord($by, $kind)) {
            throw ValidationException::withMessages(['kind' => __('You may not record this kind of stock change.')]);
        }

        if ($product->has_variants) {
            throw ValidationException::withMessages(['product_id' => __('This product has variations: change its stock on the product page.')]);
        }

        $note = trim((string) ($input['note'] ?? ''));
        $fields = [
            'product_id' => $product->getKey(),
            'company_id' => $product->company_id,
            'type' => self::KINDS[$kind],
            'note' => $note !== '' ? mb_substr($note, 0, 1000) : null,
            'created_by' => $by->getKey(),
        ];

        if (filled($input['warehouse_id'] ?? null)) {
            $fields['warehouse_id'] = (int) $input['warehouse_id'];
        }

        if ($kind === self::KIND_ADJUST) {
            $counted = $input['counted'] ?? null;

            if (! is_numeric($counted) || (int) $counted < 0 || (int) $counted > self::MAX_QUANTITY) {
                throw ValidationException::withMessages(['counted' => __('Enter the counted quantity (0 or more).')]);
            }

            if ($note === '') {
                throw ValidationException::withMessages(['note' => __('Write why the count is being corrected.')]);
            }

            $current = isset($fields['warehouse_id'])
                ? $this->stock->stockForProductInWarehouse((int) $product->getKey(), (int) $fields['warehouse_id'])
                : (int) $product->fresh()->stock;
            $delta = (int) $counted - $current;

            if ($delta === 0) {
                throw ValidationException::withMessages(['counted' => __('The count already matches the stock.')]);
            }

            $fields['quantity'] = $delta;
            $fields['reason'] = mb_substr($note, 0, 255);
        } else {
            $quantity = $input['quantity'] ?? null;

            if (! is_numeric($quantity) || (int) $quantity <= 0) {
                throw ValidationException::withMessages(['quantity' => __('Quantity must be more than 0.')]);
            }

            if ((int) $quantity > self::MAX_QUANTITY) {
                throw ValidationException::withMessages(['quantity' => __('Quantity is too large.')]);
            }

            $fields['quantity'] = (int) $quantity;
            $fields['unit_price'] = $this->price($input['unit_price'] ?? null);

            if (in_array($kind, [self::KIND_SALE, self::KIND_RETURN], true)) {
                $fields['customer_name'] = $this->text($input['customer_name'] ?? null, 120);
                $fields['customer_phone'] = $this->text($input['customer_phone'] ?? null, 30);
                $fields['lead_id'] = $this->leadId($input['lead_id'] ?? null);
            }
        }

        return StockMovement::query()->create($fields);
    }

    /**
     * The ledger between two Dhaka dates (both included), newest first. People who do not see buying prices only get
     * sales and returns, as on the website.
     */
    public function ledgerQuery(?string $from, ?string $to, ?string $type, ?User $viewer): Builder
    {
        $types = $this->seesBuyingPrices($viewer) ? self::LEDGER_TYPES : ['sale', 'return'];

        if ($type !== null && $type !== '' && $type !== 'all') {
            $types = in_array($type, $types, true) ? [$type] : ['sale'];
        }

        return StockMovement::query()
            ->whereIn('type', $types)
            ->when($this->dayStart($from), fn (Builder $query, CarbonInterface $start) => $query->where('created_at', '>=', $start))
            ->when($this->dayStart($to), fn (Builder $query, CarbonInterface $end) => $query->where('created_at', '<', $end->addDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * The totals of a ledger: entries, pieces and money (quantity × price of one piece; a line without a price adds
     * nothing to the money).
     *
     * @return array{entries: int, units: int, amount: float}
     */
    public function ledgerTotals(Builder $ledger): array
    {
        $rows = (clone $ledger)->reorder()->get(['quantity', 'unit_price']);

        return [
            'entries' => $rows->count(),
            'units' => (int) $rows->sum(fn (StockMovement $row): int => abs((int) $row->quantity)),
            'amount' => round((float) $rows->sum(fn (StockMovement $row): float => abs((int) $row->quantity) * (float) $row->unit_price), 2),
        ];
    }

    /**
     * The numbers of the stock desk's cards (the website's `inventorySummary()`): today's sales, this month's sales net
     * of returns with the profit (only when every product sold this month has a buying price and every line a price),
     * the last 7 days, low stock, the stock value at buying price and the 5 best sellers of the last 30 days. Without
     * the right to see buying prices `profit` and `stock_value` are null.
     *
     * @return array<string, mixed>
     */
    public function summary(?User $viewer, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now())->timezone(\App\Support\LocalTime::zone());
        $today = $now->startOfDay();
        $monthStart = $now->startOfMonth();
        $weekStart = $today->subDays(6);

        $sales = fn (CarbonInterface $from) => StockMovement::query()
            ->where('type', 'sale')
            ->where('created_at', '>=', $this->appTime($from))
            ->get(['id', 'product_id', 'quantity', 'unit_price', 'created_at']);

        $todaySales = $sales($today);
        $weekSales = $sales($weekStart);
        $month = StockMovement::query()
            ->whereIn('type', ['sale', 'return'])
            ->where('created_at', '>=', $this->appTime($monthStart))
            ->with(['product' => fn ($query) => $query->select(['id', 'cost_price'])])
            ->get(['id', 'type', 'product_id', 'quantity', 'unit_price']);

        $amount = fn ($rows): float => round((float) $rows->sum(fn (StockMovement $row): float => abs((int) $row->quantity) * (float) $row->unit_price), 2);
        $units = fn ($rows): int => (int) $rows->sum(fn (StockMovement $row): int => abs((int) $row->quantity));
        $cost = fn ($rows): float => (float) $rows->sum(fn (StockMovement $row): float => abs((int) $row->quantity) * (float) $row->product?->cost_price);

        $sold = $month->where('type', 'sale');
        $returned = $month->where('type', 'return');
        $monthAmount = round($amount($sold) - $amount($returned), 2);
        $costKnown = $sold->isNotEmpty() && $month->every(
            fn (StockMovement $row): bool => (float) $row->product?->cost_price > 0 && ($row->type !== 'sale' || $row->unit_price !== null)
        );
        $seesBuyingPrices = $this->seesBuyingPrices($viewer);

        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $start = $weekStart->addDays($i);
            $rows = $weekSales->filter(fn (StockMovement $row): bool => CarbonImmutable::instance($row->created_at)->timezone(\App\Support\LocalTime::zone())->isSameDay($start));
            $days[] = ['date' => $start->toDateString(), 'amount' => $amount($rows), 'units' => $units($rows)];
        }

        $lowStock = app(LowStockAlertService::class)->query()->where('reorder_level', '>', 0);
        $lowStockCount = (clone $lowStock)->count();

        $top = StockMovement::query()
            ->where('type', 'sale')
            ->where('created_at', '>=', $this->appTime($today->subDays(29)))
            ->selectRaw('product_id, SUM(ABS(quantity)) as units')
            ->groupBy('product_id')
            ->orderByDesc('units')
            ->limit(5)
            ->get();
        $names = Product::query()->withTrashed()->whereKey($top->pluck('product_id'))->pluck('name', 'id');

        return [
            'today' => ['amount' => $amount($todaySales), 'units' => $units($todaySales), 'count' => $todaySales->count()],
            'month' => [
                'amount' => $monthAmount,
                'units' => $units($sold) - $units($returned),
                'count' => $sold->count(),
                'profit' => $seesBuyingPrices && $costKnown ? round($monthAmount - ($cost($sold) - $cost($returned)), 2) : null,
            ],
            'last_7_days' => $days,
            'low_stock' => $lowStock->orderBy('stock')->orderBy('name')->limit(20)->get(['id', 'name', 'stock', 'unit', 'reorder_level'])
                ->map(fn (Product $product): array => [
                    'id' => $product->getKey(),
                    'name' => $product->name,
                    'stock' => (int) $product->stock,
                    'unit' => $product->unit,
                    'low_stock_level' => (int) $product->reorder_level,
                ])->all(),
            'low_stock_count' => $lowStockCount,
            'stock_value' => $seesBuyingPrices ? $this->stockValue() : null,
            'top_selling' => $top->map(fn ($row): array => [
                'product_id' => (int) $row->product_id,
                'name' => (string) ($names[$row->product_id] ?? ''),
                'units' => (int) $row->units,
            ])->all(),
        ];
    }

    /** What the stock on the shelves cost: pieces × buying price, else × selling price when no buying price is set. */
    public function stockValue(): float
    {
        return round((float) Product::query()
            ->where('stock', '>', 0)
            ->selectRaw('COALESCE(SUM(stock * CASE WHEN cost_price > 0 THEN cost_price ELSE COALESCE(sale_price, price, 0) END), 0) as value')
            ->value('value'), 2);
    }

    /** The start of a Dhaka date ("2026-12-11") in the app's own time zone, or null for an empty / wrong date. */
    public function dayStart(?string $date): ?CarbonImmutable
    {
        if ($date === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        try {
            return $this->appTime(CarbonImmutable::createFromFormat('!Y-m-d', $date, \App\Support\LocalTime::zone()));
        } catch (\Throwable) {
            return null;
        }
    }

    protected function appTime(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->timezone(\App\Support\LocalTime::zone());
    }

    protected function price(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || (float) $value < 0) {
            throw ValidationException::withMessages(['unit_price' => __('Enter a price of 0 or more.')]);
        }

        return round((float) $value, 2);
    }

    protected function text(mixed $value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** A lead of the current company (the company scope), or null. */
    protected function leadId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $lead = Lead::query()->find((int) $value);

        if ($lead === null) {
            throw ValidationException::withMessages(['lead_id' => __('That lead was not found.')]);
        }

        return (int) $lead->getKey();
    }
}
