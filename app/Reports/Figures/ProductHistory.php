<?php

namespace App\Reports\Figures;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Purchases\PurchaseResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\User;
use App\Reports\ReportBreakdown;
use App\Reports\ReportColumn;
use App\Support\LocalTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * What a product page and the Product report say about one product besides its sales figures: since when it has
 * a history, its latest orders and the purchases it came in on.
 */
final class ProductHistory
{
    /**
     * From the first order or purchase with this product to today (or a later dated one): "all time" without
     * years of empty months in front of it.
     *
     * @return array{from: string, to: string}
     */
    public static function allTime(int $productId): array
    {
        $orders = self::ordersWith($productId);
        $purchases = self::purchasesWith($productId);
        $today = LocalTime::now()->toDateString();
        $day = fn (mixed $value): ?string => $value ? substr((string) $value, 0, 10) : null;

        $first = collect([$day((clone $orders)->min('order_date')), $day((clone $purchases)->min('purchase_date'))])->filter()->min();
        $last = collect([$today, $day((clone $orders)->max('order_date')), $day((clone $purchases)->max('purchase_date'))])->filter()->max();

        return ['from' => $first ?? $today, 'to' => $last];
    }

    /** The newest orders with this product, whatever their status or date; null for who may not see orders. */
    public static function latestOrders(int $productId, int $limit = 10): ?ReportBreakdown
    {
        if (! Auth::user()?->can('viewAny', Order::class)) {
            return null;
        }

        $orders = self::ordersWith($productId)
            ->with('customer')
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $items = OrderItem::query()
            ->where('product_id', $productId)
            ->whereIn('order_id', $orders->modelKeys())
            ->toBase()
            ->groupBy('order_id')
            ->selectRaw('order_id, sum(quantity) as quantity, sum(subtotal) as amount')
            ->get()
            ->keyBy('order_id');

        $rows = $orders->map(fn (Order $order): array => [
            'order_id' => $order->getKey(),
            'date' => substr((string) $order->getRawOriginal('order_date'), 0, 10),
            'invoice' => $order->order_number,
            'customer' => $order->customer?->name,
            'quantity' => (int) ($items[$order->getKey()]->quantity ?? 0),
            'amount' => (float) ($items[$order->getKey()]->amount ?? 0),
            'state' => SalesFigures::bucketOf((string) $order->status, $order->delivery_status),
        ]);

        return ReportBreakdown::make('latest_orders', __('Latest 10 orders'))
            ->columns([
                ReportColumn::date('date', __('Date')),
                ReportColumn::text('invoice', __('Invoice'))
                    ->linkTo(fn (array $row): string => OrderResource::getUrl('view', ['record' => $row['order_id']])),
                ReportColumn::text('customer', __('Customer')),
                ReportColumn::number('quantity', __('Qty')),
                ReportColumn::money('amount', __('Amount')),
                ReportColumn::badge('state', __('Status'))->labels(SalesFigures::bucketLabels())->colors([
                    SalesFigures::DELIVERED => 'success',
                    SalesFigures::SHIPPING => 'info',
                    SalesFigures::PROCESSING => 'warning',
                    SalesFigures::AWAITING => 'gray',
                    SalesFigures::RETURNED => 'danger',
                    SalesFigures::CANCELLED => 'danger',
                ]),
            ])
            ->rows($rows)
            ->badges();
    }

    /**
     * The purchases of the period that had this product, newest first; null for who may not see purchases.
     * Buy prices only for who may see cost prices.
     */
    public static function purchases(int $productId, CarbonInterface $from, CarbonInterface $to, ?int $limit = null): ?ReportBreakdown
    {
        if (! self::canSeePurchases()) {
            return null;
        }

        $canSeeCost = User::currentCanSeeCostPrice();

        $purchases = self::purchasesWith($productId)
            ->whereDate('purchase_date', '>=', $from->toDateString())
            ->whereDate('purchase_date', '<=', $to->toDateString())
            ->with(['supplier', 'items' => fn ($items) => $items->where('product_id', $productId)])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->when($limit !== null, fn (Builder $query): Builder => $query->limit($limit))
            ->get();

        $rows = $purchases->map(function (Purchase $purchase) use ($canSeeCost): array {
            $stage = PurchaseFigures::stageOf($purchase->status);
            $ordered = (int) $purchase->items->sum('quantity');
            // A draft is not ordered yet and a cancelled purchase brings nothing: no money to add up.
            $counts = ! in_array($stage, [PurchaseFigures::STAGE_DRAFT, PurchaseFigures::STAGE_CANCELLED], true);
            $amount = (float) $purchase->items->sum('subtotal');
            $landed = $purchase->items->sum(fn (PurchaseItem $item): float => (float) $item->landed_unit_cost * (int) $item->quantity);

            return [
                'purchase_id' => $purchase->getKey(),
                'date' => substr((string) $purchase->getRawOriginal('purchase_date'), 0, 10),
                'number' => $purchase->purchase_number,
                'supplier' => $purchase->supplier?->name,
                'state' => $stage,
                'ordered' => $ordered,
                'received' => $stage === PurchaseFigures::STAGE_RECEIVED
                    ? (int) $purchase->items->sum(fn (PurchaseItem $item): int => $item->sellableQuantity())
                    : null,
                'coming' => self::isComing($stage) ? $ordered : null,
                'unit_cost' => $canSeeCost && $ordered > 0 ? round($amount / $ordered, 2) : null,
                'landed' => $canSeeCost && $ordered > 0 && $landed > 0 ? round($landed / $ordered, 2) : null,
                'amount' => $canSeeCost && $counts ? $amount : null,
            ];
        });

        $columns = [
            ReportColumn::date('date', __('Date')),
            ReportColumn::text('number', __('Purchase'))
                ->linkTo(fn (array $row): string => PurchaseResource::getUrl('view', ['record' => $row['purchase_id']])),
            ReportColumn::text('supplier', __('Supplier')),
            ReportColumn::badge('state', __('Status'))->labels(PurchaseFigures::stageLabels())->colors([
                PurchaseFigures::STAGE_DRAFT => 'gray',
                PurchaseFigures::STAGE_IN_CHINA => 'warning',
                PurchaseFigures::STAGE_ON_THE_WAY => 'info',
                PurchaseFigures::STAGE_RECEIVED => 'success',
                PurchaseFigures::STAGE_CANCELLED => 'danger',
            ]),
            ReportColumn::number('ordered', __('Ordered')),
            ReportColumn::number('received', __('Received'))->sum(),
            ReportColumn::number('coming', __('Coming'))->sum(),
        ];

        if ($canSeeCost) {
            $columns[] = ReportColumn::money('unit_cost', __('Buy price'));
            $columns[] = ReportColumn::money('landed', __('Landed cost per piece'));
            $columns[] = ReportColumn::money('amount', __('Amount'))->sum();
        }

        return ReportBreakdown::make('purchases', __('Purchases of this product'))
            ->columns($columns)
            ->rows($rows)
            ->badges()
            ->wide();
    }

    /** Pieces bought and not received yet, whatever their date: what is on its way. */
    public static function comingPieces(int $productId): int
    {
        return (int) PurchaseItem::query()
            ->where('product_id', $productId)
            ->whereIn('purchase_id', Purchase::query()->whereIn('status', Purchase::ALL_OPEN_FLOW_STATUSES)->select('id'))
            ->sum('quantity');
    }

    public static function canSeePurchases(): bool
    {
        return (bool) Auth::user()?->can('viewAny', Purchase::class);
    }

    private static function isComing(string $stage): bool
    {
        return in_array($stage, [PurchaseFigures::STAGE_IN_CHINA, PurchaseFigures::STAGE_ON_THE_WAY], true);
    }

    /** @return Builder<Order> */
    private static function ordersWith(int $productId): Builder
    {
        return Order::query()->whereIn('id', OrderItem::query()->where('product_id', $productId)->select('order_id'));
    }

    /** @return Builder<Purchase> */
    private static function purchasesWith(int $productId): Builder
    {
        return Purchase::query()->whereIn('id', PurchaseItem::query()->where('product_id', $productId)->select('purchase_id'));
    }
}
