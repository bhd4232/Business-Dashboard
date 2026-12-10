<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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
 * - A line that already has its Sale movement is left alone, so running it twice changes nothing. (Checked per line, not
 *   per order, so a line that was left alone the first time can still be taken out later.)
 * - Returned and cancelled orders are not touched (a cancelled order never left, a returned one comes back); they are
 *   counted in the report. Returned pieces on a delivered order are not deducted either (Nuport's "Cancelled /
 *   Returned / Damaged Qty"), unless $gross is true; the report counts them.
 * - A product the owner lists as "already counted" (see skippedSkus()) is left alone: its stock figure was counted
 *   after the sales, so deducting them again would count them twice (owner's 2026-12-06 report: some products' stock
 *   is the old total, others is already the net figure). Every other product is taken out as before.
 * - A Nuport line that names a product which has colours / variations but no colour cannot be deducted anywhere (that
 *   product's stock is the sum of its colours), so it is never posted as a movement that changes nothing: it is listed
 *   as "not taken out" until the order's line gets a colour.
 * - The movements use the same key a normal order's sale uses (product, variant, "sale", the order), so if an order is
 *   ever turned into a live one its sale is updated, never doubled. They are dated like the order and carry
 *   MARKER as their reason, which is how undo() finds exactly these movements and nothing else.
 * - Stock may go below zero: the goods already left. That is also true for a colour (variation) and for a product that
 *   shares its stock with another company's product (StockPool): the deduction never fails or stops at zero because
 *   the entered stock was too small. The report lists every product that would, so stock can be corrected (purchases,
 *   adjustments) before or after. The website gets one product update per product at the end, not one per movement.
 */
class NuportHistoryStockService
{
    public const MARKER = 'Nuport import: stock deducted afterwards';

    private const LIST_LIMIT = 15;

    /** @var list<string>|null */
    protected ?array $skip = null;

    /** The SKUs the owner said are already counted, remembered per company so the next preview starts with them. */
    public static function skipSettingKey(?int $companyId = null): ?string
    {
        $companyId ??= app(CompanyContext::class)->company()?->getKey();

        return $companyId ? 'nuport_stock_skip_'.$companyId : null;
    }

    /**
     * SKUs separated by new lines, commas, semicolons or spaces, case does not matter.
     *
     * @return list<string>
     */
    public static function parseSkus(string $text): array
    {
        return collect(preg_split('/[\s,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(fn (string $sku): string => mb_strtolower(trim($sku)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** The SKUs as typed (case kept), one per line, so the remembered list reads the way the owner wrote it. */
    public static function cleanSkuText(string $text): string
    {
        $seen = [];

        foreach (preg_split('/[\s,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $sku) {
            $seen[mb_strtolower($sku)] ??= trim($sku);
        }

        return implode("\n", $seen);
    }

    /** Uses this list instead of the remembered one (the command's --skip option, tests). */
    public function skipping(array|string $skus): static
    {
        $this->skip = is_array($skus) ? self::parseSkus(implode(' ', $skus)) : self::parseSkus($skus);

        return $this;
    }

    /** @return list<string> lower-case SKUs of the products to leave alone */
    public function skippedSkus(): array
    {
        if ($this->skip === null) {
            $key = self::skipSettingKey();
            $this->skip = $key ? self::parseSkus((string) AppSetting::getValue($key, '')) : [];
        }

        return $this->skip;
    }

    /**
     * Works out what would be deducted, without saving anything.
     *
     * @return array{
     *     orders: int, already: int, excluded: array<string, int>,
     *     deduct_orders: int, lines: int, pieces: int, returned_pieces: int,
     *     products: array<string, array{product_id: int, variant_id: ?int, sku: string, name: string, quantity: int, stock: int}>,
     *     skipped: array<string, array{product_id: int, variant_id: ?int, sku: string, name: string, quantity: int, stock: int}>,
     *     unsplit: array<string, array{product_id: int, variant_id: ?int, sku: string, name: string, quantity: int, stock: int}>,
     *     negative: list<array{sku: string, name: string, stock: int, quantity: int, after: int}>,
     *     order_ids: list<int>
     * }
     */
    public function plan(bool $gross = false): array
    {
        $report = [
            'orders' => 0, 'already' => 0, 'excluded' => [],
            'deduct_orders' => 0, 'lines' => 0, 'pieces' => 0, 'returned_pieces' => 0,
            'products' => [], 'skipped' => [], 'unsplit' => [], 'negative' => [], 'order_ids' => [],
        ];

        $this->historyOrders()->chunk(200, function ($orders) use (&$report, $gross): void {
            $inspected = $this->inspect($orders, $gross);

            foreach ($orders as $order) {
                $report['orders']++;

                if (! $order->isAccounted()) {
                    $report['excluded'][$order->status] = ($report['excluded'][$order->status] ?? 0) + 1;

                    continue;
                }

                $lines = $inspected[$order->getKey()];
                $report['returned_pieces'] += $lines['returned'];

                foreach (['skipped', 'unsplit'] as $bucket) {
                    foreach ($lines[$bucket] as $key => $row) {
                        $this->addTo($report[$bucket], $key, $row);
                    }
                }

                if ($lines['rows'] === []) {
                    if ($lines['had'] > 0) {
                        $report['already']++;
                    }

                    continue;
                }

                $report['deduct_orders']++;
                $report['order_ids'][] = (int) $order->getKey();

                foreach ($lines['rows'] as $key => $row) {
                    $report['lines']++;
                    $report['pieces'] += $row['quantity'];
                    $this->addTo($report['products'], $key, $row);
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
            $inspected = $this->inspect($orders, $gross);

            foreach ($orders as $order) {
                try {
                    DB::transaction(function () use ($order, $inspected, &$done, &$touched): void {
                        $warehouseId = $order->warehouse_id ?: Warehouse::defaultIdForCompany((int) $order->company_id);

                        foreach ($inspected[$order->getKey()]['rows'] as $row) {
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
                            $movement->allowNegativeVariantStock = true;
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
                // A colour that went below zero gets back exactly what was taken, it is not stopped at zero on the way.
                $movement->allowNegativeVariantStock = true;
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

        if (($report['skipped'] ?? []) !== []) {
            $lines[] = __(':pieces pieces of :count products are left alone because you said their stock is already counted: :list', [
                'pieces' => array_sum(array_column($report['skipped'], 'quantity')),
                'count' => count($report['skipped']),
                'list' => $this->shorten(array_map(
                    fn (array $row): string => $row['sku'].' ('.$row['quantity'].')',
                    array_values($report['skipped']),
                )),
            ]);
        }

        if (($report['unsplit'] ?? []) !== []) {
            $lines[] = __(':pieces pieces of :count products are NOT taken out: the product has colours but the Nuport order names no colour, so there is nothing to take them from: :list', [
                'pieces' => array_sum(array_column($report['unsplit'], 'quantity')),
                'count' => count($report['unsplit']),
                'list' => $this->shorten(array_map(
                    fn (array $row): string => $row['sku'].' ('.$row['quantity'].')',
                    array_values($report['unsplit']),
                )),
            ]);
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

    /**
     * One row per product or colour for the full list the owner can open in a spreadsheet: what its stock is now, what the
     * old orders take, and what is left. The products that go lowest come first.
     *
     * @param  array<string, mixed>  $report  plan()
     * @return list<array{0: string, 1: string, 2: int, 3: int, 4: int, 5: string}>
     */
    public function listRows(array $report): array
    {
        $rows = [];

        foreach ([
            'products' => __('Taken out of stock'),
            'skipped' => __('Left alone (already counted)'),
            'unsplit' => __('Not taken out (colour missing on the order)'),
        ] as $bucket => $label) {
            foreach ($report[$bucket] ?? [] as $row) {
                $after = $bucket === 'products' ? $row['stock'] - $row['quantity'] : $row['stock'];
                $rows[] = [$row['sku'], $row['name'], (int) $row['stock'], (int) $row['quantity'], (int) $after, $label];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a[4], $a[0]] <=> [$b[4], $b[0]]);

        return $rows;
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
     * What to do with the lines of each order in the chunk: the rows to take out now, the ones left alone on purpose, the
     * ones that cannot be taken out (product with colours, none named), the pieces Nuport lists as returned, and how many
     * of the order's lines already have their sale.
     *
     * @param  Collection<int, Order>  $orders
     * @return array<int, array{rows: array<string, array<string, mixed>>, skipped: array<string, array<string, mixed>>, unsplit: array<string, array<string, mixed>>, returned: int, had: int}>
     */
    protected function inspect(Collection $orders, bool $gross): array
    {
        $existing = StockMovement::query()
            ->where('type', 'sale')
            ->where('reference_type', Order::class)
            ->whereIn('reference_id', $orders->modelKeys())
            ->get(['reference_id', 'product_id', 'product_variant_id'])
            ->mapWithKeys(fn (StockMovement $movement): array => [
                $movement->reference_id.':'.$movement->product_id.':'.((int) $movement->product_variant_id ?: 0) => true,
            ]);

        $items = $orders->flatMap->items;
        $products = Product::query()->withTrashed()->whereIn('id', $items->pluck('product_id')->filter()->unique())->get(['id', 'sku', 'has_variants'])->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $items->pluck('product_variant_id')->filter()->unique())->get(['id', 'sku'])->keyBy('id');
        $skip = array_flip($this->skippedSkus());

        $result = [];

        foreach ($orders as $order) {
            $lines = ['rows' => [], 'skipped' => [], 'unsplit' => [], 'returned' => 0, 'had' => 0];

            foreach ($order->items as $item) {
                $ordered = (int) $item->quantity;
                $back = $gross ? 0 : min(max((int) $item->returned_quantity, 0), $ordered);
                $lines['returned'] += $back;
                $quantity = $ordered - $back;

                if ($quantity <= 0 || ! $item->product_id) {
                    continue;
                }

                $variantId = $item->product_variant_id ? (int) $item->product_variant_id : null;
                $key = $item->product_id.':'.($variantId ?? 0);

                if ($existing->has($order->getKey().':'.$key)) {
                    $lines['had']++;

                    continue;
                }

                $row = ['product_id' => (int) $item->product_id, 'variant_id' => $variantId, 'quantity' => $quantity];
                $productSku = mb_strtolower((string) $products->get($item->product_id)?->sku);
                $sku = mb_strtolower((string) ($variantId ? $variants->get($variantId)?->sku : '')) ?: $productSku;

                if ($skip !== [] && (isset($skip[$sku]) || isset($skip[$productSku]))) {
                    $this->addTo($lines['skipped'], $key, $row);
                } elseif ($variantId === null && $products->get($item->product_id)?->has_variants) {
                    $this->addTo($lines['unsplit'], $key, $row);
                } else {
                    $this->addTo($lines['rows'], $key, $row);
                }
            }

            $result[$order->getKey()] = $lines;
        }

        return $result;
    }

    /** @param  array<string, array<string, mixed>>  $bucket */
    protected function addTo(array &$bucket, string $key, array $row): void
    {
        if (isset($bucket[$key])) {
            $bucket[$key]['quantity'] += $row['quantity'];
        } else {
            $bucket[$key] = $row + ['sku' => '', 'name' => '', 'stock' => 0];
        }
    }

    /**
     * Adds the SKU, name and current stock to every product in the plan and lists the ones that would go below zero.
     *
     * @param  array<string, mixed>  $report
     */
    protected function describeProducts(array &$report): void
    {
        $all = collect($report['products'])->merge($report['skipped'])->merge($report['unsplit']);
        $productIds = $all->pluck('product_id')->unique()->all();
        $variantIds = $all->pluck('variant_id')->filter()->unique()->all();
        $products = Product::query()->withTrashed()->whereIn('id', $productIds)->get(['id', 'sku', 'name', 'stock'])->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $variantIds)->get(['id', 'sku', 'stock'])->keyBy('id');

        foreach (['products', 'skipped', 'unsplit'] as $bucket) {
            foreach ($report[$bucket] as &$row) {
                $product = $products->get($row['product_id']);
                $variant = $row['variant_id'] ? $variants->get($row['variant_id']) : null;
                $row['sku'] = (string) ($variant?->sku ?: $product?->sku);
                $row['name'] = (string) $product?->name;
                $row['stock'] = (int) ($variant ? $variant->stock : $product?->stock);
            }
            unset($row);
        }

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

    /**
     * One website stock update per product instead of one per movement, also for the products that share their stock with
     * it (a pool member in another company changes stock too, though none of its own movements were saved).
     *
     * @param  list<int|string>  $productIds
     */
    protected function tellWebsite(array $productIds): void
    {
        $products = Product::query()->withoutGlobalScopes()->whereIn('id', $productIds)->get();
        $poolIds = $products->pluck('stock_pool_id')->filter()->unique();

        if ($poolIds->isNotEmpty()) {
            $products = $products->merge(Product::query()->withoutGlobalScopes()->whereIn('stock_pool_id', $poolIds)->get())->unique('id');
        }

        foreach ($products as $product) {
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
