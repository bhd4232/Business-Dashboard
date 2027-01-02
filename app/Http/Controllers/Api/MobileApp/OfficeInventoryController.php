<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Services\PurchaseWorkflowService;
use App\Services\StockMovementService;
use App\Services\WarehouseTransferService;
use App\Support\BanglaDigits;
use App\Support\CompanyMedia;
use App\Support\LocalTime;
use App\Support\RecordReference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ERP Inventory, Purchases & Suppliers on the mobile app
 * (docs/mobile-app/STOCK-API-PLAN.md).
 *
 * Uses StockMovement / StockMovementService, WarehouseTransferService and
 * PurchaseWorkflowService directly — zero invented business rules.
 */
class OfficeInventoryController extends Controller
{
    public const LIST_LIMIT = 80;

    /** The newest movements a stock card shows; the rest are counted (`more`) and stay on the web's Stock Movements. */
    public const CARD_LIMIT = 60;

    public const IN_TRANSIT_PURCHASE_STATUSES = Purchase::ALL_OPEN_FLOW_STATUSES;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected StockMovementService $stockService,
        protected WarehouseTransferService $transfers,
        protected PurchaseWorkflowService $purchaseWorkflow,
    ) {}

    public function stock(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('inventory.view')) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query('q', ''));
        $lowOnly = filter_var($request->query('low_stock', false), FILTER_VALIDATE_BOOLEAN);
        $warehouseFilter = (int) $request->query('warehouse_id', 0);
        // The CEO Warehouse picks one company first (owner 2026-12-13): `company_id` keeps the list to it,
        // and `category_id` to one product category of that company.
        $companyFilter = (int) $request->query('company_id', 0);
        $categoryFilter = (int) $request->query('category_id', 0);
        $canUpdate = $user->hasPermission('inventory.update');

        $companies = $this->staffAccess->companiesFor($user);
        if ($companyFilter > 0) {
            $companies = $companies->filter(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)->values();
            if ($companies->isEmpty()) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
            }
        }

        $warehouses = [];
        $categories = [];
        $items = [];
        $inStockCount = 0;
        $lowStockCount = 0;

        foreach ($companies as $company) {
            $this->context->within($company, function () use ($company, $search, $lowOnly, $warehouseFilter, $categoryFilter, $canUpdate, &$warehouses, &$categories, &$items, &$inStockCount, &$lowStockCount): void {
                // The categories that hold active products, with how many (for the chips under the search bar).
                $categoryCounts = Product::query()
                    ->where('is_active', true)
                    ->whereNotNull('category_id')
                    ->selectRaw('category_id, count(*) as aggregate')
                    ->groupBy('category_id')
                    ->pluck('aggregate', 'category_id');
                if ($categoryCounts->isNotEmpty()) {
                    Category::query()->whereIn('id', $categoryCounts->keys())->orderBy('name')->get(['id', 'name'])
                        ->each(function (Category $category) use ($company, $categoryCounts, &$categories): void {
                            $categories[] = [
                                'company_id' => (int) $company->getKey(),
                                'id' => (int) $category->getKey(),
                                'name' => (string) $category->name,
                                'count' => (int) ($categoryCounts[$category->getKey()] ?? 0),
                            ];
                        });
                }

                $companyWarehouses = Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
                foreach ($companyWarehouses as $w) {
                    $warehouses[] = [
                        'company_id' => (int) $company->getKey(),
                        'id' => (int) $w->getKey(),
                        'name' => (string) $w->name,
                    ];
                }

                $selectedWarehouse = $warehouseFilter > 0
                    ? $companyWarehouses->first(fn (Warehouse $w): bool => (int) $w->getKey() === $warehouseFilter)
                    : null;

                if ($warehouseFilter > 0 && ! $selectedWarehouse) {
                    return;
                }

                $products = Product::query()
                    ->where('is_active', true)
                    ->when($categoryFilter > 0, fn (Builder $q) => $q->where('category_id', $categoryFilter))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('sku', 'like', '%'.$search.'%')))
                    ->orderBy('name')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($products as $product) {
                    $qty = $selectedWarehouse
                        ? $this->stockService->stockForProductInWarehouse((int) $product->getKey(), (int) $selectedWarehouse->getKey())
                        : (int) ($product->stock ?? 0);
                    $reorder = (int) ($product->reorder_level ?? 0);
                    $isLow = $qty <= $reorder;

                    if ($qty > 0) {
                        $inStockCount++;
                    }
                    if ($isLow) {
                        $lowStockCount++;
                    }
                    if ($lowOnly && ! $isLow) {
                        continue;
                    }

                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $product->getKey(),
                        'name' => (string) $product->name,
                        'sku' => $product->sku,
                        'stock' => $qty,
                        'reorder_level' => $reorder,
                        'is_low_stock' => $isLow,
                        'price' => $this->decimal($product->sale_price ?: $product->price ?: 0),
                        'can_update' => $canUpdate,
                        // The website's own picture and short text (owner 2026-12-15); none → the card shows no picture.
                        'image_url' => $this->productImage($product, $company),
                        'short_description' => $this->shortText($product->short_description),
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => ($b['is_low_stock'] <=> $a['is_low_stock']) ?: strcasecmp($a['name'], $b['name']));

        return response()->json([
            'ok' => true,
            'in_stock_count' => $inStockCount,
            'low_stock_count' => $lowStockCount,
            'can_update' => $canUpdate,
            'warehouses' => $warehouses,
            'categories' => $categories,
            'damage_sources' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
            ], StockMovement::damageSources(), array_keys(StockMovement::damageSources()))),
            'items' => array_slice($items, 0, self::LIST_LIMIT),
        ]);
    }

    public function adjust(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.update', function (Company $company) use ($request): JsonResponse {
            $data = $request->validate([
                'product_id' => ['required', 'integer'],
                'warehouse_id' => ['nullable', 'integer'],
                // `count` (ERP audit A7): the shelf was counted; the ledger gets the difference as an adjustment, the
                // same as the website's Stock Desk count correction (StockDeskService, KIND_ADJUST).
                'type' => ['required', 'string', Rule::in(['adjustment', 'damage', 'count'])],
                'quantity' => ['required_unless:type,count', 'nullable', 'integer', 'not_in:0'],
                'counted' => ['required_if:type,count', 'nullable', 'integer', 'min:0', 'max:1000000'],
                'damage_source' => ['nullable', 'string', Rule::in(array_keys(StockMovement::damageSources()))],
                'reason' => ['required', 'string', 'max:200'],
                'note' => ['nullable', 'string', 'max:300'],
            ]);

            $product = Product::query()->find((int) $data['product_id']);
            if (! $product) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
            }

            $warehouseId = ! empty($data['warehouse_id'])
                ? (int) Warehouse::query()->where('is_active', true)->findOrFail((int) $data['warehouse_id'])->getKey()
                : Warehouse::defaultIdForCompany((int) $company->getKey());

            $counting = $data['type'] === 'count';
            $was = null;

            if ($counting) {
                if ($product->has_variants) {
                    return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('This product has variations: change its stock on the product page.')], 422);
                }

                $was = $this->stockService->stockForProductInWarehouse((int) $product->getKey(), $warehouseId);
                $qty = (int) $data['counted'] - $was;

                if ($qty === 0) {
                    return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('The count already matches the stock.')], 422);
                }
            } else {
                $qty = (int) $data['quantity'];
            }

            if ($data['type'] === 'damage' && $qty > 0) {
                $qty = -$qty;
            }

            try {
                StockMovement::query()->create([
                    'company_id' => $company->getKey(),
                    'warehouse_id' => $warehouseId,
                    'product_id' => $product->getKey(),
                    'type' => $counting ? 'adjustment' : (string) $data['type'],
                    'quantity' => $qty,
                    'reason' => trim((string) $data['reason']),
                    'damage_source' => $data['type'] === 'damage' ? ($data['damage_source'] ?? StockMovement::DAMAGE_SOURCE_OTHER) : null,
                    'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                ]);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not update stock.'),
                ], 422);
            }

            return response()->json([
                'ok' => true,
                'stock' => (int) ($product->fresh()->stock ?? 0),
                'difference' => $qty,
                'message' => $counting
                    ? __('Counted :counted, the books said :was: :difference recorded.', ['counted' => BanglaDigits::number((int) $data['counted']), 'was' => BanglaDigits::number($was), 'difference' => ($qty > 0 ? '+' : '').BanglaDigits::number($qty)])
                    : __('Stock updated.'),
            ]);
        });
    }

    public function transfer(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.update', function () use ($request): JsonResponse {
            $data = $request->validate([
                'product_id' => ['required', 'integer'],
                'from_warehouse_id' => ['required', 'integer'],
                'to_warehouse_id' => ['required', 'integer'],
                'quantity' => ['required', 'integer', 'min:1'],
                'note' => ['nullable', 'string', 'max:300'],
            ]);

            $product = Product::query()->find((int) $data['product_id']);
            $from = Warehouse::query()->where('is_active', true)->find((int) $data['from_warehouse_id']);
            $to = Warehouse::query()->where('is_active', true)->find((int) $data['to_warehouse_id']);

            if (! $product || ! $from || ! $to) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
            }

            try {
                $this->transfers->transfer($product, null, $from, $to, (int) $data['quantity'], $data['note'] ?? null);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not transfer stock.'),
                ], 422);
            }

            return response()->json(['ok' => true, 'message' => __('Stock transferred.')]);
        });
    }

    /**
     * GET office/inventory/{company}/products/{product}/card — one product's stock card, as an ERP's item ledger:
     * pieces in each active warehouse, and the newest stock movements with what each one left on the shelf.
     * Every figure is the ledger's own (StockMovementService); nothing new is worked out here. `warehouse_id`
     * keeps the movements and the balance to one warehouse. A product in a stock pool shares one total with
     * the other companies (no warehouse split, no running balance), and a product with variants keeps its stock
     * on the variants, so neither gets the running balance either.
     */
    public function stockCard(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.view', function (Company $company) use ($request, $product): JsonResponse {
            $record = Product::query()->find($product);
            if (! $record) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
            }

            $warehouses = Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
            $warehouseId = (int) $request->query('warehouse_id', 0);
            $warehouse = $warehouseId > 0 ? $warehouses->first(fn (Warehouse $w): bool => (int) $w->getKey() === $warehouseId) : null;
            if ($warehouseId > 0 && ! $warehouse) {
                return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
            }

            $pooled = $record->stock_pool_id !== null;
            $withBalance = ! $pooled && ! $record->has_variants;

            $perWarehouse = $pooled ? [] : $warehouses->map(fn (Warehouse $w): array => [
                'id' => (int) $w->getKey(),
                'name' => (string) $w->name,
                'stock' => $this->stockService->stockForProductInWarehouse((int) $record->getKey(), (int) $w->getKey()),
            ])->values()->all();

            $query = StockMovement::query()
                ->where('product_id', $record->getKey())
                ->when($warehouse, fn (Builder $q) => $q->where('warehouse_id', $warehouse->getKey()));
            $total = (clone $query)->count();

            $movements = (clone $query)
                ->with(['warehouse:id,name', 'productVariant:id,name,sku', 'creator:id,name'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::CARD_LIMIT)
                ->get();

            // The balance after the newest movement is what is on the shelf now; each older one is found by
            // taking the newer movements back out (the ledger's own signed quantities).
            $balance = $withBalance
                ? ($warehouse
                    ? $this->stockService->stockForProductInWarehouse((int) $record->getKey(), (int) $warehouse->getKey())
                    : (int) ($record->stock ?? 0))
                : null;

            $rows = [];
            foreach ($movements as $movement) {
                $signed = (int) $movement->signed_quantity;
                // A move between godowns is a pair of adjustment rows with one transfer group (WarehouseTransferService):
                // named as the move it is, as the web's Transfer history does, not as a count correction.
                $isGodownMove = filled($movement->transfer_group);
                $rows[] = [
                    'id' => (int) $movement->getKey(),
                    'date' => $movement->created_at?->copy()->timezone(LocalTime::zone())->toDateString(),
                    'time' => LocalTime::time($movement->created_at),
                    'type' => (string) $movement->type,
                    'type_label' => $isGodownMove
                        ? __('Warehouse transfer')
                        : __(StockMovement::TYPES[$movement->type] ?? ucfirst((string) $movement->type)),
                    'quantity' => $signed,
                    'balance_after' => $balance,
                    'warehouse' => $movement->warehouse?->name,
                    'variant' => $movement->productVariant ? (string) ($movement->productVariant->name ?: $movement->productVariant->sku) : null,
                    'reason' => StockMovement::textForScreen($movement->reason),
                    'note' => StockMovement::textForScreen($movement->note),
                    'damage_source' => $movement->damage_source ? (StockMovement::damageSources()[$movement->damage_source] ?? null) : null,
                    'reference' => $isGodownMove ? null : RecordReference::label($movement->reference_type, $movement->reference_id),
                    'by' => $movement->creator?->name,
                ];
                if ($balance !== null) {
                    $balance -= $signed;
                }
            }

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                'product' => [
                    'id' => (int) $record->getKey(),
                    'name' => (string) $record->name,
                    'sku' => $record->sku,
                    'unit' => (string) ($record->unit ?: 'pcs'),
                    'stock' => (int) ($record->stock ?? 0),
                    'reorder_level' => (int) ($record->reorder_level ?? 0),
                    'is_low_stock' => (int) ($record->stock ?? 0) <= (int) ($record->reorder_level ?? 0),
                ],
                'pooled' => $pooled,
                'has_balance' => $withBalance,
                'warehouse_id' => $warehouse ? (int) $warehouse->getKey() : null,
                'warehouses' => $perWarehouse,
                'movements' => $rows,
                'more' => max(0, $total - count($rows)),
            ]);
        });
    }

    public function purchases(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('purchasing.view')) {
            return $this->forbidden();
        }

        $inTransitOnly = filter_var($request->query('in_transit', false), FILTER_VALIDATE_BOOLEAN);
        $search = trim((string) $request->query('q', ''));
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $inTransitOnly, $search, &$items): void {
                $rows = Purchase::query()
                    ->with('supplier:id,name')
                    ->withCount('items')
                    ->when($inTransitOnly, fn (Builder $q) => $q->whereIn('status', self::IN_TRANSIT_PURCHASE_STATUSES))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('purchase_number', 'like', '%'.$search.'%')
                        ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', '%'.$search.'%'))))
                    ->orderByDesc('purchase_date')
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $purchase) {
                    $status = (string) $purchase->status;
                    $inTransit = in_array($status, self::IN_TRANSIT_PURCHASE_STATUSES, true);

                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $purchase->getKey(),
                        'purchase_number' => (string) $purchase->purchase_number,
                        'supplier_name' => (string) ($purchase->supplier?->name ?? __('No supplier')),
                        'purchase_date' => $purchase->purchase_date?->toDateString(),
                        'status' => $status,
                        'status_label' => __(Purchase::STATUSES[$status] ?? ucfirst($status)),
                        'in_transit' => $inTransit,
                        'items_count' => (int) ($purchase->items_count ?? 0),
                        'total_amount' => $this->decimal($purchase->total_amount ?? 0),
                        'due_amount' => $this->decimal($purchase->due_amount ?? 0),
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => ($b['in_transit'] <=> $a['in_transit']) ?: strcmp((string) ($b['purchase_date'] ?? ''), (string) ($a['purchase_date'] ?? '')));

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function purchaseShow(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inCompany($request, $company, 'purchasing.view', function (Company $company, User $user) use ($purchase): JsonResponse {
            $record = Purchase::query()
                ->with(['supplier:id,name,phone', 'warehouse:id,name', 'items.product:id,name,sku', 'shipments:id,purchase_id,tracking_number,carrier,status,estimated_arrival'])
                ->findOrFail($purchase);

            return response()->json(['ok' => true, ...$this->purchaseDetailPayload($company, $user, $record)]);
        });
    }

    public function purchaseAdvance(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            $data = $request->validate([
                'status' => ['required', 'string', Rule::in(array_keys(Purchase::STATUSES))],
                'note' => ['nullable', 'string', 'max:300'],
                'date' => ['nullable', 'date_format:Y-m-d'],
                'without_bank_copy' => ['nullable', 'boolean'],
            ]);

            $record = Purchase::query()->findOrFail($purchase);
            $journey = app(\App\Ims\Warehouse\ImportJourneyActions::class);

            // Owner 2026-12-13/14: the bank's LC or TT copy is asked for before the goods leave the factory;
            // owner 2026-12-26: the person may choose to move without it.
            $withoutBankCopy = $data['status'] !== Purchase::STATUS_CANCELLED && $journey->needsBankCopy($record);
            if ($withoutBankCopy && ! $request->boolean('without_bank_copy')) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => $journey::bankCopyMissingMessage()], 422);
            }

            try {
                $this->purchaseWorkflow->transition($record, (string) $data['status'], $data['note'] ?? null, $data['date'] ?? null);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not update purchase status.'),
                ], 422);
            }

            if ($withoutBankCopy) {
                $journey->recordBankCopySkipped($record, (string) $data['status']);
            }

            $fresh = $record->fresh()->load(['supplier:id,name,phone', 'warehouse:id,name', 'items.product:id,name,sku', 'shipments:id,purchase_id,tracking_number,carrier,status,estimated_arrival']);

            return response()->json(['ok' => true, ...$this->purchaseDetailPayload($company, $user, $fresh)]);
        });
    }

    /** Correct the day and note of a finished step (ImportJourneyActions::correctStepRefusal()). */
    public function purchaseStepDate(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            $record = Purchase::query()->findOrFail($purchase);
            $refusal = app(\App\Ims\Warehouse\ImportJourneyActions::class)->correctStepRefusal($request, $record);

            if ($refusal !== null) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => $refusal], 422);
            }

            $fresh = $record->fresh()->load(['supplier:id,name,phone', 'warehouse:id,name', 'items.product:id,name,sku', 'shipments:id,purchase_id,tracking_number,carrier,status,estimated_arrival']);

            return response()->json(['ok' => true, ...$this->purchaseDetailPayload($company, $user, $fresh)]);
        });
    }

    public function suppliers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('purchasing.view')) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query('q', ''));
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $search, &$items): void {
                $rows = Supplier::query()
                    ->where('is_active', true)
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('company_name', 'like', '%'.$search.'%')))
                    ->orderBy('name')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $supplier) {
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $supplier->getKey(),
                        'name' => (string) $supplier->name,
                        'company_label' => $supplier->company_name,
                        'phone' => $supplier->phone,
                        'email' => $supplier->email,
                        'balance' => $this->decimal($supplier->current_balance ?? 0),
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    /** @return array<string, mixed> */
    protected function purchaseDetailPayload(Company $company, User $user, Purchase $purchase): array
    {
        $status = (string) $purchase->status;
        $canUpdate = $user->hasPermission('purchasing.update');
        $allowed = $canUpdate ? ($purchase->transitions()[$status] ?? []) : [];
        $flow = $purchase->flow();
        $currentIndex = array_search($status, $flow, true);

        return [
            ...$this->companyKeys($company),
            'id' => (int) $purchase->getKey(),
            'purchase_number' => (string) $purchase->purchase_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'supplier_name' => (string) ($purchase->supplier?->name ?? __('No supplier')),
            'supplier_phone' => $purchase->supplier?->phone,
            'warehouse_name' => $purchase->warehouse?->name,
            'status' => $status,
            'status_label' => __(Purchase::STATUSES[$status] ?? ucfirst($status)),
            'total_amount' => $this->decimal($purchase->total_amount ?? 0),
            'paid_amount' => $this->decimal($purchase->paid_amount ?? 0),
            'due_amount' => $this->decimal($purchase->due_amount ?? 0),
            'can_update' => $canUpdate,
            'needs_bank_copy' => app(\App\Ims\Warehouse\ImportJourneyActions::class)->needsBankCopy($purchase),
            'allowed_transitions' => array_values(array_map(fn (string $s): array => [
                'key' => $s,
                'label' => __(Purchase::STATUSES[$s] ?? ucfirst($s)),
            ], $allowed)),
            'flow' => array_values(array_map(fn (string $step, int $idx): array => [
                'key' => $step,
                'label' => __(Purchase::STATUSES[$step] ?? ucfirst($step)),
                'done' => $currentIndex !== false && $idx <= $currentIndex,
                'date' => $purchase->stepDate($step),
                'note' => ($purchase->latestStepTransitions()[$step] ?? null)?->note,
                'can_edit' => $canUpdate && $purchase->hasReachedStep($step),
            ], $flow, array_keys($flow))),
            'items' => $purchase->items->map(fn (PurchaseItem $item): array => [
                'id' => (int) $item->getKey(),
                'name' => (string) ($item->product?->name ?? __('Product')),
                'quantity' => (int) $item->quantity,
                'unit_cost' => $this->decimal($item->unit_cost ?? 0),
            ])->values()->all(),
            'shipments' => $purchase->shipments->map(fn (Shipment $s): array => [
                'id' => (int) $s->getKey(),
                'tracking_number' => $s->tracking_number,
                'carrier' => $s->carrier,
                'status' => __(Shipment::STATUSES[$s->status] ?? ucfirst((string) $s->status)),
                'estimated_arrival' => $s->estimated_arrival?->toDateString(),
            ])->values()->all(),
        ];
    }

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): JsonResponse => $read($company, $user));
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    /** The product's website picture as a full address, or null (a path that cannot be read is no picture). */
    protected function productImage(Product $product, Company $company): ?string
    {
        if (blank($product->image)) {
            return null;
        }

        try {
            return CompanyMedia::filamentPublicUrl((string) $product->image, $company) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /** The website's short description as one plain line (no HTML), at most 140 letters. */
    protected function shortText(mixed $text): ?string
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $plain === '' ? null : mb_strimwidth($plain, 0, 140, '…');
    }

    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
