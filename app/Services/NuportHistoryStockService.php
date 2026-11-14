<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Takes the pieces of the orders copied in from Nuport out of stock afterwards (owner request 2026-11-14).
 *
 * Why it is needed: a Nuport import is history, so NuportOrderImportService never creates stock movements for it
 * (OrderWorkflowService::sync() skips Order::isHistoricalImport()). That rule assumed the stock figures in the ERP were
 * counted after those sales; the owner's figures were not, so the delivered orders must come off stock. This service
 * posts the missing "Sale" movement for every imported history order that is in a stock-taking status (Confirmed,
 * Processing, Completed, the same statuses a normal order takes stock in).
 *
 * Rules:
 * - Only orders that came from the import as history (source nuport_import). Open orders imported as live orders
 *   already took stock when they were imported.
 * - An order that already has a Sale movement is left alone, so running it twice changes nothing.
 * - Returned and cancelled orders are not touched (a cancelled order never left, a returned one comes back); they are
 *   counted in the report. Returned pieces on a delivered order are not deducted either (Nuport's "Cancelled /
 *   Returned / Damaged Qty"), unless $gross is true; the report counts them.
 * - The movements use the same key a normal order's sale uses (product, variant, "sale", the order), so if an order is
 *   ever turned into a live one its sale is updated, never doubled. They are dated like the order and carry
 *   MARKER as their reason, which is how undo() finds exactly these movements and nothing else.
 * - Stock may go below zero: the goods already left. The report lists every product that would, so stock can be
 *   corrected (purchases, adjustments) before or after. The website gets one product update per product at the end,
 *   not one per movement.
 */
class NuportHistoryStockService
{
    public const MARKER = 'Nuport import: stock deducted afterwards';

    private const LIST_LIMIT = 15;

    /**
     * Works out what would be deducted, without saving anything.
     *
     * @return array{
     *     orders: int, already: int, excluded: array<string, int>,
     *     deduct_orders: int, lines: int, pieces: int, returned_pieces: int,
     *     products: array<string, array{product_id: int, variant_id: ?int, sku: string, name: string, quantity: int, stock: int}>,
     *     negative: list<array{sku: string, name: string, stock: int, quantity: int, after: int}>,
     *     order_ids: list<int>
     * }
     */
    public function plan(bool $gross = false): array
    {
        $report = [
            'orders' => 0, 'already' => 0, 'excluded' => [],
            'deduct_orders' => 0, 'lines' => 0, 'pieces' => 0, 'returned_pieces' => 0,
            'products' => [], 'negative' => [], 'order_ids' => [],
        ];

        $this->historyOrders()->chunk(200, function ($orders) use (&$report, $gross): void {
            $alreadyDeducted = StockMovement::query()
                ->where('type', 'sale')
                ->where('reference_type', Order::class)
                ->whereIn('reference_id', $orders->modelKeys())
                ->pluck('reference_id')
                ->flip();

            foreach ($orders as $order) {
                $report['orders']++;

                if (! $order->isAccounted()) {
                    $report['excluded'][$order->status] = ($report['excluded'][$order->status] ?? 0) + 1;

                    continue;
                }

                if ($alreadyDeducted->has($order->getKey())) {
                    $report['already']++;

                    continue;
                }

                $lines = $this->linesFor($order, $gross);
                $report['returned_pieces'] += $lines['returned'];

                if ($lines['rows'] === []) {
                    continue;
                }

                $report['deduct_orders']++;
                $report['order_ids'][] = (int) $order->getKey();

                foreach ($lines['rows'] as $key => $row) {
                    $report['lines']++;
                    $report['pieces'] += $row['quantity'];

                    if (isset($report['products'][$key])) {
                        $report['products'][$key]['quantity'] += $row['quantity'];
                    } else {
                        $report['products'][$key] = $row + ['sku' => '', 'name' => '', 'stock' => 0];
                    }
                }
            }
        });

        $this->describeProducts($report);

        return $report;
    }

    /**
     * Posts the movements, oldest order first. Each order is saved as a whole or not at all.
     *
     * @return array{orders: int, movements: int, pieces: int, failed: array<int, string>}
     */
    public function apply(bool $gross = false): array
    {
        // About 1,300 orders take a while: let it finish even if the browser gives up (a second run only continues).
        @set_time_limit(0);
        ignore_user_abort(true);

        $plan = $this->plan($gross);
        $done = ['orders' => 0, 'movements' => 0, 'pieces' => 0, 'failed' => []];
        $touched = [];

        foreach (array_chunk($plan['order_ids'], 100) as $ids) {
            $orders = $this->historyOrders()->whereIn('id', $ids)->get();

            foreach ($orders as $order) {
                try {
                    DB::transaction(function () use ($order, $gross, &$done, &$touched): void {
                        $warehouseId = $order->warehouse_id ?: Warehouse::defaultIdForCompany((int) $order->company_id);

                        foreach ($this->linesFor($order, $gross)['rows'] as $row) {
                            $movement = new StockMovement([
                                'company_id' => $order->company_id,
                                'warehouse_id' => $warehouseId,
                                'product_id' => $row['product_id'],
                                'product_variant_id' => $row['variant_id'],
                                'type' => 'sale',
                                'quantity' => $row['quantity'],
                                'reason' => self::MARKER,
                                'reference_type' => Order::class,
                                'reference_id' => $order->getKey(),
                                'note' => 'Invoice '.$order->order_number,
                            ]);
                            // Dated like the order, so the history reads in the right order.
                            $movement->created_at = $order->created_at;
                            $movement->updated_at = $order->created_at;
                            $movement->allowNegativeStock = true;
                            $movement->skipWebsiteWebhook = true;
                            $movement->save();

                            $touched[$row['product_id']] = true;
                            $done['movements']++;
                            $done['pieces'] += $row['quantity'];
                        }

                        $done['orders']++;
                    });
                } catch (\Throwable $exception) {
                    $done['failed'][(int) $order->getKey()] = $exception->getMessage();
                }
            }
        }

        $this->tellWebsite(array_keys($touched));

        return $done;
    }

    /**
     * What undo() would remove: the movements this service posted.
     */
    public function undoPlan(): array
    {
        $query = $this->marked();

        return ['movements' => (clone $query)->count(), 'pieces' => (int) (clone $query)->sum('quantity')];
    }

    /**
     * Removes exactly the movements this service posted (found by MARKER), giving the stock back.
     *
     * @return array{movements: int, pieces: int}
     */
    public function undo(): array
    {
        $removed = ['movements' => 0, 'pieces' => 0];
        $touched = [];

        $this->marked()->orderByDesc('id')->chunkById(200, function ($movements) use (&$removed, &$touched): void {
            foreach ($movements as $movement) {
                $touched[$movement->product_id] = true;
                $removed['movements']++;
                $removed['pieces'] += (int) $movement->quantity;
                $movement->skipWebsiteWebhook = true;
                $movement->delete();
            }
        });

        $this->tellWebsite(array_keys($touched));

        return $removed;
    }

    /**
     * @param  array<string, mixed>  $report  plan()
     * @return list<string>
     */
    public function summary(array $report, bool $dryRun, bool $cli = true): array
    {
        $lines = [
            __(':count Nuport orders were imported as history.', ['count' => $report['orders']]),
            __(':count of them already have a stock sale and are left alone.', ['count' => $report['already']]),
        ];

        foreach ($report['excluded'] as $status => $count) {
            $lines[] = __(':status orders are not deducted: :count.', [
                'status' => __(Order::STATUSES[$status] ?? $status),
                'count' => $count,
            ]);
        }

        $replace = [
            'orders' => $report['deduct_orders'],
            'lines' => $report['lines'],
            'pieces' => $report['pieces'],
            'products' => count($report['products']),
        ];
        $lines[] = $dryRun
            ? __(':orders orders (:lines lines, :pieces pieces, :products products) would be taken out of stock.', $replace)
            : __(':orders orders (:lines lines, :pieces pieces, :products products) were taken out of stock.', $replace);

        if ($report['returned_pieces'] > 0) {
            $lines[] = $cli
                ? __(':count returned, cancelled or damaged pieces on delivered orders are not deducted (add --gross to deduct them too).', ['count' => $report['returned_pieces']])
                : __(':count returned, cancelled or damaged pieces on delivered orders are not deducted (turn on "Also take the returned, cancelled or damaged pieces" to deduct them too).', ['count' => $report['returned_pieces']]);
        }

        if ($report['negative'] !== []) {
            $lines[] = __(':count products go below zero stock: :list', [
                'count' => count($report['negative']),
                'list' => $this->shorten(array_map(
                    fn (array $row): string => $row['sku'].' ('.$row['stock'].' → '.$row['after'].')',
                    $report['negative'],
                )),
            ]);
        }

        if ($dryRun && $report['deduct_orders'] > 0) {
            $lines[] = $cli
                ? __('Nothing was saved. Check that the stock figures in the ERP were NOT already counted after these sales, then run again with --apply. --undo --apply takes it back.')
                : __('Nothing was saved. Check that the stock figures in the ERP were NOT already counted after these sales, then turn "Preview only" off and start again. "Take back an earlier deduction" undoes it.');
        }

        return $lines;
    }

    /** @return Builder<Order> */
    protected function historyOrders()
    {
        return Order::query()
            ->where('source', Order::SOURCE_NUPORT_IMPORT)
            ->with('items')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /** @return Builder<StockMovement> */
    protected function marked()
    {
        return StockMovement::query()
            ->where('type', 'sale')
            ->where('reference_type', Order::class)
            ->where('reason', self::MARKER);
    }

    /**
     * The pieces to take out for one order, grouped by product and variant.
     *
     * @return array{rows: array<string, array{product_id: int, variant_id: ?int, quantity: int}>, returned: int}
     */
    protected function linesFor(Order $order, bool $gross): array
    {
        $rows = [];
        $returned = 0;

        foreach ($order->items as $item) {
            $ordered = (int) $item->quantity;
            $back = $gross ? 0 : min(max((int) $item->returned_quantity, 0), $ordered);
            $returned += $gross ? 0 : $back;
            $quantity = $ordered - $back;

            if ($quantity <= 0 || ! $item->product_id) {
                continue;
            }

            $variantId = $item->product_variant_id ? (int) $item->product_variant_id : null;
            $key = $item->product_id.':'.($variantId ?? 0);
            $rows[$key] ??= ['product_id' => (int) $item->product_id, 'variant_id' => $variantId, 'quantity' => 0];
            $rows[$key]['quantity'] += $quantity;
        }

        return ['rows' => $rows, 'returned' => $returned];
    }

    /**
     * Adds the SKU, name and current stock to every product in the plan and lists the ones that would go below zero.
     *
     * @param  array<string, mixed>  $report
     */
    protected function describeProducts(array &$report): void
    {
        $productIds = collect($report['products'])->pluck('product_id')->unique()->all();
        $variantIds = collect($report['products'])->pluck('variant_id')->filter()->unique()->all();
        $products = Product::query()->withTrashed()->whereIn('id', $productIds)->get(['id', 'sku', 'name', 'stock'])->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $variantIds)->get(['id', 'sku', 'stock'])->keyBy('id');

        foreach ($report['products'] as $key => &$row) {
            $product = $products->get($row['product_id']);
            $variant = $row['variant_id'] ? $variants->get($row['variant_id']) : null;
            $row['sku'] = (string) ($variant?->sku ?: $product?->sku);
            $row['name'] = (string) $product?->name;
            $row['stock'] = (int) ($variant ? $variant->stock : $product?->stock);
        }
        unset($row);

        $negative = collect($report['products'])
            ->map(fn (array $row): array => $row + ['after' => $row['stock'] - $row['quantity']])
            ->filter(fn (array $row): bool => $row['after'] < 0)
            ->sortBy('after')
            ->values()
            ->all();

        $report['negative'] = array_map(
            fn (array $row): array => ['sku' => $row['sku'], 'name' => $row['name'], 'stock' => $row['stock'], 'quantity' => $row['quantity'], 'after' => $row['after']],
            $negative,
        );
    }

    /** One website stock update per product instead of one per movement. */
    protected function tellWebsite(array $productIds): void
    {
        foreach (Product::query()->whereIn('id', $productIds)->get() as $product) {
            app(WebsiteWebhookDispatcher::class)->dispatchProductUpdated($product->refresh());
        }
    }

    /** @param  list<string>  $items */
    protected function shorten(array $items): string
    {
        $shown = array_slice($items, 0, self::LIST_LIMIT);
        $more = count($items) - count($shown);

        return implode(', ', $shown).($more > 0 ? ' '.__('and :count more', ['count' => $more]) : '');
    }
}
