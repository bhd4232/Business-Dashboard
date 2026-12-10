<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Filament\Resources\Purchases\Schemas\PurchaseWizard;
use App\Http\Controllers\Controller;
use App\Ims\Warehouse\ImportPapers;
use App\Models\Category;
use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\Container;
use App\Models\LandedCostLine;
use App\Models\LcFile;
use App\Models\LcFileAttachment;
use App\Models\Product;
use App\Ims\Warehouse\ImportAlerts;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Models\PurchaseItem;
use App\Models\PurchaseStatusTransition;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\CompanyStorageService;
use App\Services\LandedCostService;
use App\Services\LcFileService;
use App\Services\MobileAppStaffAccess;
use App\Services\PurchaseQuickCreate;
use App\Services\PurchaseWorkflowService;
use App\Services\TradePortalCompanies;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Warehouse Center & China-to-BD Import Journey API for the mobile app
 * (docs/mobile-app/WAREHOUSE-PLAN.md, W1–W6 + Command Center completion).
 *
 * All business rules, transitions, document readiness checks and landed-cost
 * calculations come directly from PurchaseWorkflowService, LcFile,
 * LcFileService and LandedCostService.
 */
class OfficeWarehouseController extends Controller
{
    public const LIST_LIMIT = 80;

    public const IN_TRANSIT_STATUSES = [
        Purchase::STATUS_CHINA_PURCHASED,
        Purchase::STATUS_FACTORY_PICKUP,
        Purchase::STATUS_CHINA_PORT_SHIPPED,
        Purchase::STATUS_CHITTAGONG_ARRIVED,
        Purchase::STATUS_CHITTAGONG_UNLOADED,
        Purchase::STATUS_CHINA_AIRPORT_SHIPPED,
        Purchase::STATUS_DHAKA_AIRPORT_ARRIVED,
        Purchase::STATUS_CUSTOMS_CLEARED,
        Purchase::STATUS_IN_TRANSIT_TO_WAREHOUSE,
        Purchase::STATUS_WAREHOUSE_UNLOADED,
    ];

    public const AT_PORT_STATUSES = [
        Purchase::STATUS_CHITTAGONG_ARRIVED,
        Purchase::STATUS_CHITTAGONG_UNLOADED,
    ];

    public const PURCHASE_DOC_TYPES = ['pi', 'ci', 'pl'];

    /** LC or TT (owner 2026-12-10), in the wording the web form suggests for "Payment Method". */
    public const PAYMENT_ROUTES = [
        'lc' => '100% LC at Sight',
        'tt' => '100% TT in advance',
    ];

    /** The papers that belong to a step of the journey (the app shows their buttons on that step). */
    public const STEP_PAPERS = [
        Purchase::STATUS_CHINA_PURCHASED => ['pi', 'payment', 'lc_copy', 'tt_copy'],
        Purchase::STATUS_FACTORY_PICKUP => ['factory_documents'],
        Purchase::STATUS_CHITTAGONG_ARRIVED => ['pl'],
        Purchase::STATUS_DHAKA_AIRPORT_ARRIVED => ['pl'],
    ];

    /** Important LC fields editable from the mobile app via LcFileService::save(). */
    public const MOBILE_LC_EDIT_FIELDS = [
        'lc_bank', 'lc_number', 'lc_date', 'lc_value_usd',
        'margin_percent', 'margin_amount_bdt',
        'vessel_name', 'carrier', 'bl_number', 'bl_date', 'container_number',
        'etd', 'eta', 'doc_status', 'stage', 'note',
    ];

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected TradePortalCompanies $tradeCompanies,
        protected CompanyContext $context,
        protected PurchaseWorkflowService $purchaseWorkflow,
        protected LcFileService $lcFileService,
        protected LandedCostService $landedCostService,
        protected CompanySettingsService $settings,
        protected CompanyStorageService $storage,
        protected PurchaseQuickCreate $quickCreate,
    ) {}

    // ------------------------------------------------------------------ W1 Home

    public function home(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        $canImports = $user->hasPermission('purchasing.view');
        $canCreatePurchase = $user->hasPermission('purchasing.create');
        $canStock = $user->hasPermission('inventory.view');
        $canLc = $user->hasPermission('trade.lc');
        $canLandedCost = $user->hasPermission('trade.landed_cost');

        if (! $canImports && ! $canStock && ! $canLc) {
            return $this->forbidden();
        }

        $companyFilter = (int) $request->query('company_id', 0);
        $staffCompanies = $this->staffAccess->companiesFor($user);

        if ($companyFilter > 0 && ! $staffCompanies->contains(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)) {
            return $this->notFound();
        }

        $tradeCompanyIds = $canLc
            ? $this->tradeCompanies->for($user)->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : [];

        $inTransitCount = 0;
        $atPortCount = 0;
        $openLcCount = 0;
        $stockItemsCount = 0;
        $lowStockCount = 0;
        $activeShipmentsCount = 0;
        $activeImports = [];
        $companyCards = [];
        $lateCount = 0;
        $portOverdueCount = 0;
        /** @var array<string, float> $moneyInImports currency => total of the open imports */
        $moneyInImports = [];

        foreach ($staffCompanies as $company) {
            $companyId = (int) $company->getKey();
            $matchesFilter = $companyFilter === 0 || $companyId === $companyFilter;
            $hasTradePortal = in_array($companyId, $tradeCompanyIds, true);

            $cInTransit = 0;
            $cDraft = 0;
            $cOpenLc = 0;

            $this->context->within($company, function () use (
                $company,
                $canImports,
                $canStock,
                $canLc,
                $hasTradePortal,
                $matchesFilter,
                &$cInTransit,
                &$cDraft,
                &$cOpenLc,
                &$inTransitCount,
                &$atPortCount,
                &$openLcCount,
                &$stockItemsCount,
                &$lowStockCount,
                &$activeShipmentsCount,
                &$activeImports,
                &$lateCount,
                &$portOverdueCount,
                &$moneyInImports,
            ): void {
                if ($canImports) {
                    $cInTransit = Purchase::query()->whereIn('status', self::IN_TRANSIT_STATUSES)->count();
                    $cDraft = Purchase::query()->where('status', Purchase::STATUS_DRAFT)->count();

                    if ($matchesFilter) {
                        $inTransitCount += $cInTransit;
                        $atPortCount += Purchase::query()->whereIn('status', self::AT_PORT_STATUSES)->count();
                        $activeShipmentsCount += Shipment::query()->whereNotIn('status', ['received', 'cancelled'])->count();

                        // Every open import: money tied up, late ones and ones stuck at the port.
                        $rows = Purchase::query()
                            ->with(['supplier:id,name', ...ImportAlerts::RELATIONS])
                            ->withCount('items')
                            ->whereIn('status', self::IN_TRANSIT_STATUSES)
                            ->orderByDesc('purchase_date')
                            ->orderByDesc('id')
                            ->get();

                        $currency = strtoupper((string) ($company->currency ?: 'BDT'));
                        foreach ($rows as $purchase) {
                            $row = $this->importRowPayload($company, $purchase);
                            $moneyInImports[$currency] = ($moneyInImports[$currency] ?? 0) + (float) ($purchase->total_amount ?? 0);
                            $lateCount += $row['late'] ? 1 : 0;
                            $portOverdueCount += $row['port_overdue'] ? 1 : 0;
                            $activeImports[] = $row;
                        }
                    }
                }

                if ($canStock && $matchesFilter) {
                    $products = Product::query()->where('is_active', true)->get(['stock', 'reorder_level']);
                    foreach ($products as $product) {
                        $qty = (int) ($product->stock ?? 0);
                        $reorder = (int) ($product->reorder_level ?? 0);
                        if ($qty > 0) {
                            $stockItemsCount++;
                        }
                        if ($qty <= $reorder) {
                            $lowStockCount++;
                        }
                    }
                }

                if ($canLc && $hasTradePortal) {
                    $cOpenLc = LcFile::query()->where('stage', '!=', 'cleared')->count();
                    if ($matchesFilter) {
                        $openLcCount += $cOpenLc;
                    }
                }
            });

            $companyCards[] = [
                'id' => $companyId,
                'name' => (string) $company->name,
                'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                'in_transit_count' => $cInTransit,
                'draft_count' => $cDraft,
                'running_count' => $cInTransit + $cDraft,
                'open_lc_count' => $cOpenLc,
                'has_trade_portal' => $hasTradePortal,
            ];
        }

        usort($companyCards, function (array $a, array $b): int {
            $aScore = $a['running_count'] + $a['open_lc_count'];
            $bScore = $b['running_count'] + $b['open_lc_count'];

            return ($bScore <=> $aScore) ?: strcmp($a['name'], $b['name']);
        });

        // Problems first: stuck at the port, then late (most days first), then at the port, then newest.
        usort($activeImports, fn (array $a, array $b): int => ($b['port_overdue'] <=> $a['port_overdue'])
            ?: ($b['days_late'] <=> $a['days_late'])
            ?: ($b['at_port'] <=> $a['at_port'])
            ?: strcmp((string) ($b['purchase_date'] ?? ''), (string) ($a['purchase_date'] ?? '')));

        return response()->json([
            'ok' => true,
            'selected_company_id' => $companyFilter > 0 ? $companyFilter : null,
            'in_transit_count' => $inTransitCount,
            'at_port_count' => $atPortCount,
            'open_lc_count' => $openLcCount,
            'stock_items_count' => $stockItemsCount,
            'low_stock_count' => $lowStockCount,
            'active_shipments_count' => $activeShipmentsCount,
            'late_count' => $lateCount,
            'port_overdue_count' => $portOverdueCount,
            'port_free_days' => ImportAlerts::PORT_FREE_DAYS,
            'money_in_imports' => collect($moneyInImports)->map(fn (float $amount, string $currency): array => ['currency' => $currency, 'amount' => $this->decimal($amount)])->values()->all(),
            'can_imports' => $canImports,
            'can_create_purchase' => $canCreatePurchase,
            'can_lc' => $canLc,
            'can_create_lc' => $canLc && count($tradeCompanyIds) > 0,
            'can_landed_cost' => $canLandedCost,
            'can_shipments' => $canImports,
            'can_stock' => $canStock,
            'can_suppliers' => $canImports,
            'companies' => $companyCards,
            'active_imports' => array_slice($activeImports, 0, 5),
        ]);
    }

    // ------------------------------------------------------------------ W2 Imports

    public function imports(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('purchasing.view')) {
            return $this->forbidden();
        }

        $companyFilter = (int) $request->query('company_id', 0);
        $staffCompanies = $this->staffAccess->companiesFor($user);

        if ($companyFilter > 0 && ! $staffCompanies->contains(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)) {
            return $this->notFound();
        }

        $filter = (string) $request->query('filter', 'in_transit');
        $search = trim((string) $request->query('q', ''));

        $items = [];
        $totalCount = 0;
        $inTransitCount = 0;
        $atPortCount = 0;
        $receivedCount = 0;
        $companySummaries = [];

        foreach ($staffCompanies as $company) {
            $companyId = (int) $company->getKey();
            $matchesFilter = $companyFilter === 0 || $companyId === $companyFilter;

            $cInTransit = 0;
            $cDraft = 0;

            $this->context->within($company, function () use (
                $company,
                $filter,
                $search,
                $matchesFilter,
                &$cInTransit,
                &$cDraft,
                &$items,
                &$totalCount,
                &$inTransitCount,
                &$atPortCount,
                &$receivedCount,
            ): void {
                $cInTransit = Purchase::query()->whereIn('status', self::IN_TRANSIT_STATUSES)->count();
                $cDraft = Purchase::query()->where('status', Purchase::STATUS_DRAFT)->count();

                if (! $matchesFilter) {
                    return;
                }

                $totalCount += Purchase::query()->count();
                $inTransitCount += $cInTransit;
                $atPortCount += Purchase::query()->whereIn('status', self::AT_PORT_STATUSES)->count();
                $receivedCount += Purchase::query()->where('status', Purchase::STATUS_RECEIVED)->count();

                $rows = Purchase::query()
                    ->with(['supplier:id,name', ...ImportAlerts::RELATIONS])
                    ->withCount('items')
                    ->when($filter === 'in_transit', fn (Builder $q) => $q->whereIn('status', self::IN_TRANSIT_STATUSES))
                    ->when($filter === 'at_port', fn (Builder $q) => $q->whereIn('status', self::AT_PORT_STATUSES))
                    ->when($filter === 'received', fn (Builder $q) => $q->where('status', Purchase::STATUS_RECEIVED))
                    ->when($filter === 'draft', fn (Builder $q) => $q->where('status', Purchase::STATUS_DRAFT))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('purchase_number', 'like', '%'.$search.'%')
                        ->orWhere('lc_number', 'like', '%'.$search.'%')
                        ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', '%'.$search.'%'))))
                    ->orderByDesc('purchase_date')
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $purchase) {
                    $items[] = $this->importRowPayload($company, $purchase);
                }
            });

            $companySummaries[] = [
                'id' => $companyId,
                'name' => (string) $company->name,
                'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                'in_transit_count' => $cInTransit,
                'draft_count' => $cDraft,
                'running_count' => $cInTransit + $cDraft,
                'open_lc_count' => 0,
                'has_trade_portal' => (bool) $company->tradePortalIsOn(),
            ];
        }

        usort($companySummaries, fn (array $a, array $b): int => ($b['running_count'] <=> $a['running_count']) ?: strcmp($a['name'], $b['name']));
        usort($items, fn (array $a, array $b): int => ($b['in_transit'] <=> $a['in_transit']) ?: strcmp((string) ($b['purchase_date'] ?? ''), (string) ($a['purchase_date'] ?? '')));

        return response()->json([
            'ok' => true,
            'selected_company_id' => $companyFilter > 0 ? $companyFilter : null,
            'can_create' => $user->hasPermission('purchasing.create'),
            'total_count' => $totalCount,
            'in_transit_count' => $inTransitCount,
            'at_port_count' => $atPortCount,
            'received_count' => $receivedCount,
            'companies' => $companySummaries,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
        ]);
    }

    public function importCreateOptions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('purchasing.create')) {
            return $this->forbidden();
        }

        $companies = $this->staffAccess->companiesFor($user);
        if ($companies->isEmpty()) {
            return $this->notFound();
        }

        $companyFilter = (int) $request->query('company_id', 0);
        $company = $companyFilter > 0
            ? $companies->first(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)
            : $companies->first();

        if (! $company) {
            return $this->notFound();
        }

        $search = trim((string) $request->query('q', ''));

        $payload = $this->context->within($company, function () use ($company, $search): array {
            $suppliers = Supplier::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name', 'company_name', 'phone'])
                ->map(fn (Supplier $s): array => [
                    'id' => (int) $s->getKey(),
                    'name' => (string) $s->name,
                    'company_name' => $s->company_name,
                    'phone' => $s->phone,
                ])->values()->all();

            $warehouses = Warehouse::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'is_default'])
                ->map(fn (Warehouse $w): array => [
                    'id' => (int) $w->getKey(),
                    'name' => (string) $w->name,
                    'is_default' => (bool) $w->is_default,
                ])->values()->all();

            $products = Product::query()
                ->where('is_active', true)
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%')
                    ->orWhere('barcode', 'like', '%'.$search.'%')
                    ->orWhere('brand', 'like', '%'.$search.'%')))
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name', 'sku', 'cost_price', 'unit'])
                ->map(fn (Product $p): array => [
                    'id' => (int) $p->getKey(),
                    'name' => (string) $p->name,
                    'sku' => $p->sku,
                    'cost_price' => $this->decimal($p->cost_price ?? 0),
                    'unit' => (string) ($p->unit ?: 'pcs'),
                ])->values()->all();

            $categories = Category::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'name'])
                ->map(fn (Category $c): array => ['id' => (int) $c->getKey(), 'name' => (string) $c->name])
                ->values()->all();

            return [
                ...$this->companyKeys($company),
                'categories' => $categories,
                'default_warehouse_id' => Warehouse::defaultIdForCompany((int) $company->getKey()),
                'default_purchase_date' => now()->toDateString(),
                'suppliers' => $suppliers,
                'warehouses' => $warehouses,
                'products' => $products,
            ];
        });

        return response()->json([
            'ok' => true,
            ...$payload,
            'companies' => $companies->map(fn (Company $c): array => [
                'id' => (int) $c->getKey(),
                'name' => (string) $c->name,
                'currency' => strtoupper((string) ($c->currency ?: 'BDT')),
            ])->values()->all(),
            'statuses' => $this->choiceList(PurchaseWizard::NEW_STATUSES),
            'transport_modes' => $this->choiceList(Purchase::TRANSPORT_MODES),
        ]);
    }

    public function importStore(Request $request, int $company): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.create', function (Company $company, User $user) use ($request): JsonResponse {
            try {
                $data = $request->validate([
                    'supplier_id' => ['required', 'integer'],
                    'warehouse_id' => ['nullable', 'integer'],
                    'purchase_date' => ['required', 'date'],
                    'purchase_number' => ['nullable', 'string', 'max:255'],
                    'status' => ['required', 'string', Rule::in(array_keys(PurchaseWizard::NEW_STATUSES))],
                    'transport_mode' => ['nullable', 'string', Rule::in(array_keys(Purchase::TRANSPORT_MODES))],
                    'discount' => ['nullable', 'numeric', 'min:0'],
                    'vat' => ['nullable', 'numeric', 'min:0'],
                    'paid_amount' => ['nullable', 'numeric', 'min:0'],
                    'update_cost_price' => ['nullable', 'boolean'],
                    'delivery_terms' => ['nullable', 'string', 'max:255'],
                    'country_of_origin' => ['nullable', 'string', 'max:255'],
                    'port_of_loading' => ['nullable', 'string', 'max:255'],
                    'port_of_discharge' => ['nullable', 'string', 'max:255'],
                    'lc_number' => ['nullable', 'string', 'max:255'],
                    'note' => ['nullable', 'string', 'max:2000'],
                    'items' => ['required', 'array', 'min:1', 'max:50'],
                    'items.*.product_id' => ['required', 'integer'],
                    'items.*.quantity' => ['required', 'integer', 'min:1'],
                    'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
                    'items.*.fob_unit_price_usd' => ['nullable', 'numeric', 'min:0'],
                ], [
                    'items.required' => __('Add at least one product.'),
                    'items.min' => __('Add at least one product.'),
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the purchase form fields.'));
            }

            $supplier = Supplier::query()->where('is_active', true)->find((int) $data['supplier_id']);
            if (! $supplier) {
                return $this->refused(__('Please select a valid supplier for this company.'));
            }

            $warehouseId = ! empty($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : Warehouse::defaultIdForCompany((int) $company->getKey());

            $warehouse = $warehouseId ? Warehouse::query()->where('is_active', true)->find($warehouseId) : null;
            if (! $warehouse) {
                return $this->refused(__('Please select a valid warehouse for this company.'));
            }

            $customNumber = isset($data['purchase_number']) ? trim((string) $data['purchase_number']) : '';
            if ($customNumber !== '') {
                $exists = Purchase::query()->withTrashed()->where('purchase_number', $customNumber)->exists();
                if ($exists) {
                    return $this->refused(__('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.'));
                }
            }

            $resolvedItems = [];
            foreach ($data['items'] as $row) {
                $product = Product::query()->where('is_active', true)->find((int) $row['product_id']);
                if (! $product) {
                    return $this->refused(__('Please select valid products from this company.'));
                }
                $resolvedItems[] = [
                    'product_id' => (int) $product->getKey(),
                    'quantity' => (int) $row['quantity'],
                    'unit_cost' => round((float) $row['unit_cost'], 2),
                    'fob_unit_price_usd' => isset($row['fob_unit_price_usd']) && $row['fob_unit_price_usd'] !== ''
                        ? round((float) $row['fob_unit_price_usd'], 2)
                        : null,
                ];
            }

            $purchase = DB::transaction(function () use ($company, $supplier, $warehouse, $data, $customNumber, $resolvedItems): Purchase {
                $attributes = [
                    'company_id' => $company->getKey(),
                    'supplier_id' => $supplier->getKey(),
                    'warehouse_id' => $warehouse->getKey(),
                    'purchase_date' => $data['purchase_date'],
                    'status' => $data['status'],
                    'transport_mode' => $data['transport_mode'] ?? Purchase::MODE_SEA,
                    'discount' => round((float) ($data['discount'] ?? 0), 2),
                    'vat' => round((float) ($data['vat'] ?? 0), 2),
                    'paid_amount' => round((float) ($data['paid_amount'] ?? 0), 2),
                    'update_cost_price' => (bool) ($data['update_cost_price'] ?? false),
                    'delivery_terms' => filled($data['delivery_terms'] ?? null) ? trim((string) $data['delivery_terms']) : null,
                    'country_of_origin' => filled($data['country_of_origin'] ?? null) ? trim((string) $data['country_of_origin']) : null,
                    'port_of_loading' => filled($data['port_of_loading'] ?? null) ? trim((string) $data['port_of_loading']) : null,
                    'port_of_discharge' => filled($data['port_of_discharge'] ?? null) ? trim((string) $data['port_of_discharge']) : null,
                    'lc_number' => filled($data['lc_number'] ?? null) ? trim((string) $data['lc_number']) : null,
                    'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                ];

                if ($customNumber !== '') {
                    $attributes['purchase_number'] = $customNumber;
                }

                $record = Purchase::query()->create($attributes);

                foreach ($resolvedItems as $line) {
                    PurchaseItem::query()->create([
                        'company_id' => $company->getKey(),
                        'purchase_id' => $record->getKey(),
                        ...$line,
                    ]);
                }

                $this->purchaseWorkflow->sync($record);

                return $record;
            });

            $fresh = $purchase->fresh()->load($this->importDetailRelations());

            return response()->json([
                'ok' => true,
                'message' => __('Purchase created.'),
                ...$this->importDetailPayload($company, $user, $fresh),
            ], 201);
        });
    }

    public function importShow(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.view', function (Company $company, User $user) use ($purchase): JsonResponse {
            $record = Purchase::query()
                ->with($this->importDetailRelations())
                ->findOrFail($purchase);

            return response()->json(['ok' => true, ...$this->importDetailPayload($company, $user, $record)]);
        });
    }

    public function importAdvance(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            $status = (string) $request->input('status', '');
            $note = $request->input('note');

            if (! array_key_exists($status, Purchase::STATUSES)) {
                return $this->refused(__('Please select a valid purchase status.'));
            }
            if ($note !== null && (! is_string($note) || mb_strlen($note) > 300)) {
                return $this->refused(__('Note may not be greater than 300 characters.'));
            }

            $record = Purchase::query()->findOrFail($purchase);

            try {
                $this->purchaseWorkflow->transition($record, $status, filled($note) ? trim($note) : null);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Could not update purchase status.'));
            }

            $fresh = $record->fresh()->load($this->importDetailRelations());

            return response()->json(['ok' => true, ...$this->importDetailPayload($company, $user, $fresh)]);
        });
    }

    public function importLogistics(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            $record = Purchase::query()->with(['shipments.container', 'lcFile'])->findOrFail($purchase);

            if ($record->status === Purchase::STATUS_CANCELLED) {
                return $this->refused(__('Cancelled purchases cannot be updated.'));
            }

            try {
                $data = $request->validate([
                    'port_of_loading' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'port_of_discharge' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'delivery_terms' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'country_of_origin' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
                    'shipment_id' => ['sometimes', 'nullable', 'integer'],
                    'tracking_number' => ['sometimes', 'nullable', 'string', 'max:100'],
                    'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'transport_mode' => ['sometimes', 'nullable', 'string', Rule::in(['sea', 'air', 'road', 'rail'])],
                    'shipment_status' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(Shipment::STATUSES))],
                    'shipped_at' => ['sometimes', 'nullable', 'date'],
                    'eta' => ['sometimes', 'nullable', 'date'],
                    'etd' => ['sometimes', 'nullable', 'date'],
                    'received_at' => ['sometimes', 'nullable', 'date'],
                    'container_number' => ['sometimes', 'nullable', 'string', 'max:100'],
                    'vessel_name' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'bl_number' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'bl_date' => ['sometimes', 'nullable', 'date'],
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the shipment fields.'));
            }

            try {
                DB::transaction(function () use ($company, $user, $record, $data): void {
                    // 1. Purchase shipping fields
                    $purchaseUpdates = [];
                    foreach (['port_of_loading', 'port_of_discharge', 'delivery_terms', 'country_of_origin', 'note'] as $field) {
                        if (array_key_exists($field, $data)) {
                            $purchaseUpdates[$field] = filled($data[$field]) ? trim((string) $data[$field]) : null;
                        }
                    }
                    if ($purchaseUpdates !== []) {
                        $record->update($purchaseUpdates);
                    }

                    // 2. Shipment + Container fields
                    $hasShipmentInput = collect([
                        'tracking_number', 'carrier', 'transport_mode', 'shipment_status',
                        'shipped_at', 'eta', 'received_at', 'container_number',
                    ])->contains(fn (string $k): bool => array_key_exists($k, $data));

                    if ($hasShipmentInput) {
                        $shipment = ! empty($data['shipment_id'])
                            ? $record->shipments()->whereKey((int) $data['shipment_id'])->first()
                            : $record->shipments()->orderByDesc('id')->first();

                        $containerId = $shipment?->container_id;
                        if (array_key_exists('container_number', $data) && filled($data['container_number'])) {
                            $contNo = trim((string) $data['container_number']);
                            $container = Container::query()->firstOrCreate(
                                ['company_id' => $company->getKey(), 'container_number' => $contNo],
                                [
                                    'shipping_line' => filled($data['carrier'] ?? null) ? trim((string) $data['carrier']) : null,
                                    'origin' => $record->port_of_loading,
                                    'destination' => $record->port_of_discharge,
                                    'status' => 'in_transit',
                                    'estimated_arrival' => $data['eta'] ?? null,
                                ],
                            );
                            if (array_key_exists('eta', $data) && filled($data['eta'])) {
                                $container->update(['estimated_arrival' => $data['eta']]);
                            }
                            $containerId = $container->getKey();
                        }

                        if ($shipment) {
                            $shipUpdates = [];
                            if (array_key_exists('tracking_number', $data) && filled($data['tracking_number'])) {
                                $shipUpdates['tracking_number'] = trim((string) $data['tracking_number']);
                            }
                            if (array_key_exists('carrier', $data)) {
                                $shipUpdates['carrier'] = filled($data['carrier']) ? trim((string) $data['carrier']) : null;
                            }
                            if (array_key_exists('transport_mode', $data) && filled($data['transport_mode'])) {
                                $shipUpdates['transport_mode'] = $data['transport_mode'];
                            }
                            if (array_key_exists('shipment_status', $data) && filled($data['shipment_status'])) {
                                $shipUpdates['status'] = $data['shipment_status'];
                            }
                            if (array_key_exists('shipped_at', $data)) {
                                $shipUpdates['shipped_at'] = $data['shipped_at'] ?: null;
                            }
                            if (array_key_exists('eta', $data)) {
                                $shipUpdates['estimated_arrival'] = $data['eta'] ?: null;
                            }
                            if (array_key_exists('received_at', $data)) {
                                $shipUpdates['received_at'] = $data['received_at'] ?: null;
                            }
                            if ($containerId !== null) {
                                $shipUpdates['container_id'] = $containerId;
                            }
                            if ($shipUpdates !== []) {
                                $shipment->update($shipUpdates);
                            }
                        } elseif (filled($data['tracking_number'] ?? null) || filled($data['carrier'] ?? null) || $containerId !== null) {
                            Shipment::query()->create([
                                'company_id' => $company->getKey(),
                                'purchase_id' => $record->getKey(),
                                'container_id' => $containerId,
                                'tracking_number' => filled($data['tracking_number'] ?? null)
                                    ? trim((string) $data['tracking_number'])
                                    : ($record->purchase_number.'-SHP'),
                                'carrier' => filled($data['carrier'] ?? null) ? trim((string) $data['carrier']) : null,
                                'transport_mode' => $data['transport_mode'] ?? 'sea',
                                'status' => $data['shipment_status'] ?? 'in_transit',
                                'shipped_at' => $data['shipped_at'] ?? null,
                                'estimated_arrival' => $data['eta'] ?? null,
                                'received_at' => $data['received_at'] ?? null,
                            ]);
                        }
                    }

                    // 3. Linked LC File logistics fields via LcFileService::save() (only if trade.lc + Trade Portal enabled)
                    $lcFile = $record->lcFile;
                    if ($lcFile && $user->hasPermission('trade.lc') && $company->tradePortalIsOn()) {
                        $lcKeys = ['vessel_name', 'bl_number', 'bl_date', 'eta', 'etd', 'container_number', 'carrier', 'port_of_loading', 'port_of_discharge'];
                        $lcUpdates = array_intersect_key($data, array_flip($lcKeys));
                        if ($lcUpdates !== []) {
                            $this->lcFileService->save($lcFile, $lcUpdates);
                        }
                    }
                });
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Could not update shipment details.'));
            }

            $fresh = $record->fresh()->load($this->importDetailRelations());

            return response()->json([
                'ok' => true,
                'message' => __('Shipment details updated.'),
                ...$this->importDetailPayload($company, $user, $fresh),
            ]);
        });
    }

    public function importDocument(Request $request, int $company, int $purchase, string $type): Response
    {
        if (! in_array($type, self::PURCHASE_DOC_TYPES, true)) {
            return $this->notFound();
        }

        return $this->inStaffCompany($request, $company, 'purchasing.view', function (Company $company) use ($purchase, $type): Response {
            $record = Purchase::query()->with(['company', 'supplier', 'items.product'])->findOrFail($purchase);

            $missing = $this->purchaseDocumentMissingReason($record, $type);
            if ($missing !== null) {
                return $this->refused($missing);
            }

            $this->purchaseWorkflow->ensureDocumentNumber($record, $type);

            $bytes = Pdf::loadView("purchases.documents.{$type}", [
                'purchase' => $record,
                'company' => $this->settings->profile($record->company),
                'companyRecord' => $record->company,
                'supplier' => $record->supplier,
                'companySignaturePath' => $this->settings->documentImagePath($record->company?->signature_path, $record->company),
                'supplierSignaturePath' => $this->settings->documentImagePath($record->supplier?->signature_path, $record->company),
            ])->setPaper('a4')->output();

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $record->purchase_number) ?: 'purchase';

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$safeName.'-'.$type.'.pdf"',
            ]);
        });
    }

    // ------------------------------------------------------------------ New supplier / product from the purchase form

    /** "+ New supplier" inside the new-purchase form: the web pop-up's fields and saving code. */
    public function supplierStore(Request $request, int $company): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.create', function (Company $company) use ($request): JsonResponse {
            try {
                $data = $request->validate(PurchaseQuickCreate::supplierRules(), ['email.regex' => __(\App\Support\EmailFormat::MESSAGE)]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the supplier fields.'));
            }

            $data = array_map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $data);
            $supplier = $this->quickCreate->supplier($data);

            return response()->json([
                'ok' => true,
                'message' => __('Supplier added.'),
                'supplier' => [
                    'id' => (int) $supplier->getKey(),
                    'name' => (string) $supplier->name,
                    'company_name' => $supplier->company_name,
                    'phone' => $supplier->phone,
                ],
            ], 201);
        });
    }

    /** "+ New item" inside the new-purchase form: the web's product pop-up (SKU / barcode unique in the company). */
    public function productStore(Request $request, int $company): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.create', function (Company $company) use ($request): JsonResponse {
            try {
                $data = $request->validate(PurchaseQuickCreate::productRules((int) $company->getKey()));
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the product fields.'));
            }

            $data = array_map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $data);
            $product = DB::transaction(fn (): Product => $this->quickCreate->product($data));

            return response()->json([
                'ok' => true,
                'message' => __('Product added.'),
                'product' => [
                    'id' => (int) $product->getKey(),
                    'name' => (string) $product->name,
                    'sku' => $product->sku,
                    'cost_price' => $this->decimal($product->cost_price ?? 0),
                    'unit' => (string) ($product->unit ?: 'pcs'),
                ],
            ], 201);
        });
    }

    // ------------------------------------------------------------------ Journey: mode, payment, papers

    /** Sea or air (owner 2026-12-10); only before the goods leave China. */
    public function importTransportMode(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            $record = Purchase::query()->findOrFail($purchase);

            try {
                $this->purchaseWorkflow->changeTransportMode($record, (string) $request->input('transport_mode', ''));
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please choose sea or air.'));
            }

            return response()->json(['ok' => true, ...$this->importDetailPayload($company, $user, $record->fresh()->load($this->importDetailRelations()))]);
        });
    }

    /**
     * LC or TT: written into the purchase's own "Payment Method" field with the ERP's wording,
     * so the PI prints it as before. A typed text wins over the two presets.
     */
    public function importPaymentTerms(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            try {
                $data = $request->validate([
                    'route' => ['required', 'string', Rule::in(array_keys(self::PAYMENT_ROUTES))],
                    'text' => ['nullable', 'string', 'max:255'],
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please choose LC or TT.'));
            }

            $record = Purchase::query()->findOrFail($purchase);
            if ($record->status === Purchase::STATUS_CANCELLED) {
                return $this->refused(__('Cancelled purchases cannot be updated.'));
            }

            $text = filled($data['text'] ?? null) ? trim((string) $data['text']) : self::PAYMENT_ROUTES[$data['route']];
            $record->update(['payment_method_summary' => $text]);

            return response()->json(['ok' => true, ...$this->importDetailPayload($company, $user, $record->fresh()->load($this->importDetailRelations()))]);
        });
    }

    /** Upload a journey paper (LC copy, TT copy, factory documents, other) from the camera or a file. */
    public function importAttachmentUpload(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            $record = Purchase::query()->findOrFail($purchase);

            try {
                $data = $request->validate([
                    'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
                    'kind' => ['required', 'string', Rule::in(array_keys(PurchaseAttachment::KINDS))],
                    'label' => ['nullable', 'string', 'max:150'],
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please upload a PDF, JPG or PNG file up to 10 MB.'));
            }

            $uploaded = $request->file('file');
            $bytes = $uploaded->get();
            if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > PurchaseAttachment::MAX_BYTES) {
                return $this->refused(__('Please upload a PDF, JPG or PNG file up to 10 MB.'));
            }

            $ext = strtolower((string) ($uploaded->guessExtension() ?: $uploaded->getClientOriginalExtension() ?: 'pdf'));
            if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                return $this->refused(__('Only PDF, JPG and PNG files are allowed.'));
            }

            $this->storeJourneyPaper(
                $company, $user, $record, (string) $data['kind'],
                Str::limit(trim((string) $uploaded->getClientOriginalName()) ?: ('paper.'.$ext), 240, ''),
                (string) ($uploaded->getMimeType() ?: ($ext === 'pdf' ? 'application/pdf' : 'image/jpeg')),
                $ext, $bytes,
                filled($data['label'] ?? null) ? trim((string) $data['label']) : null,
            );

            return response()->json([
                'ok' => true,
                'message' => __('Paper saved.'),
                ...$this->importDetailPayload($company, $user, $record->fresh()->load($this->importDetailRelations())),
            ], 201);
        });
    }

    /**
     * "Save to an import" from the mailbox: copies an e-mail attachment onto the import (owner 2026-12-10,
     * the factory's documents). Only for a person who may open that mailbox and update that purchase.
     */
    public function importAttachmentFromEmail(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company, User $user) use ($request, $purchase): JsonResponse {
            try {
                $data = $request->validate([
                    'email_attachment_id' => ['required', 'integer'],
                    'kind' => ['nullable', 'string', Rule::in(array_keys(PurchaseAttachment::KINDS))],
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please pick an attachment.'));
            }

            $record = Purchase::query()->findOrFail($purchase);

            $file = EmailAttachment::withoutGlobalScopes()->where('company_id', $company->getKey())->find((int) $data['email_attachment_id']);
            $mailboxId = $file ? EmailMessage::withoutGlobalScopes()->whereKey($file->message_id)->value('mailbox_id') : null;

            if (! $file || $mailboxId === null || ! $user->hasPermission('crm.view') || ! $user->canOpenEmailMailbox((int) $mailboxId)) {
                return $this->notFound();
            }

            if ((int) $file->size > PurchaseAttachment::MAX_BYTES) {
                return $this->refused(__('This attachment is larger than 10 MB.'));
            }

            $ext = strtolower((string) pathinfo((string) $file->filename, PATHINFO_EXTENSION));
            if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                return $this->refused(__('Only PDF, JPG and PNG files are allowed.'));
            }

            try {
                $bytes = $this->storage->readPrivate((string) $file->path, $company);
            } catch (InvalidArgumentException) {
                $bytes = null;
            }
            if ($bytes === null || $bytes === '') {
                return $this->notFound();
            }

            $this->storeJourneyPaper(
                $company, $user, $record, (string) ($data['kind'] ?? PurchaseAttachment::KIND_FACTORY_DOCUMENTS),
                Str::limit((string) $file->filename, 240, ''), (string) ($file->mime ?: 'application/octet-stream'),
                $ext, $bytes, null, (int) $file->getKey(),
            );

            return response()->json([
                'ok' => true,
                'message' => __('Saved to :number.', ['number' => $record->purchase_number]),
                ...$this->importDetailPayload($company, $user, $record->fresh()->load($this->importDetailRelations())),
            ], 201);
        });
    }

    public function importAttachmentDownload(Request $request, int $company, int $purchase, int $attachment): Response
    {
        return $this->inStaffCompany($request, $company, 'purchasing.view', function (Company $company) use ($purchase, $attachment): Response {
            $record = Purchase::query()->findOrFail($purchase);
            $item = $record->attachments()->whereKey($attachment)->first();

            if (! $item) {
                return $this->notFound();
            }

            $bytes = $this->storage->readPrivate($item->path, $company);
            if ($bytes === null) {
                return $this->notFound();
            }

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $item->filename) ?: 'paper';

            return response($bytes, 200, [
                'Content-Type' => $item->mime ?: 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        });
    }

    /** Stores one journey paper (ImportPapers); an LC copy moves the LC file to "LC opened". */
    protected function storeJourneyPaper(Company $company, User $user, Purchase $purchase, string $kind, string $filename, string $mime, string $ext, string $bytes, ?string $label = null, ?int $emailAttachmentId = null): PurchaseAttachment
    {
        $name = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) === $ext ? $filename : $filename.'.'.$ext;

        return app(ImportPapers::class)->storePurchasePaper($company, (int) $user->getKey(), $purchase, $kind, $name, $mime, $bytes, $label, $emailAttachmentId);
    }

    // ------------------------------------------------------------------ W3 LC Files

    public function lcFiles(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('trade.lc')) {
            return $this->forbidden();
        }

        $companyFilter = (int) $request->query('company_id', 0);
        $tradeCompanies = $this->tradeCompanies->for($user);

        if ($companyFilter > 0 && ! $tradeCompanies->contains(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)) {
            return $this->notFound();
        }

        $stageFilter = trim((string) $request->query('stage', ''));
        $search = trim((string) $request->query('q', ''));

        $items = [];
        $totalCount = 0;
        $openCount = 0;
        $clearedCount = 0;
        $discrepancyCount = 0;
        $companySummaries = [];

        foreach ($tradeCompanies as $company) {
            $companyId = (int) $company->getKey();
            $matchesFilter = $companyFilter === 0 || $companyId === $companyFilter;
            $cOpen = 0;

            $this->context->within($company, function () use (
                $company,
                $stageFilter,
                $search,
                $matchesFilter,
                &$cOpen,
                &$items,
                &$totalCount,
                &$openCount,
                &$clearedCount,
                &$discrepancyCount,
            ): void {
                $cOpen = LcFile::query()->where('stage', '!=', 'cleared')->count();

                if (! $matchesFilter) {
                    return;
                }

                $totalCount += LcFile::query()->count();
                $openCount += $cOpen;
                $clearedCount += LcFile::query()->where('stage', 'cleared')->count();
                $discrepancyCount += LcFile::query()->where('doc_status', 'discrepancy_pending')->count();

                $rows = LcFile::query()
                    ->with(['purchase.supplier:id,name', 'purchase.items'])
                    ->when($stageFilter !== '' && array_key_exists($stageFilter, LcFile::STAGES), fn (Builder $q) => $q->where('stage', $stageFilter))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('lc_bank', 'like', '%'.$search.'%')
                        ->orWhere('vessel_name', 'like', '%'.$search.'%')
                        ->orWhere('bl_number', 'like', '%'.$search.'%')
                        ->orWhereHas('purchase', fn (Builder $p) => $p
                            ->where('lc_number', 'like', '%'.$search.'%')
                            ->orWhere('purchase_number', 'like', '%'.$search.'%')
                            ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', '%'.$search.'%')))))
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $file) {
                    $items[] = $this->lcRowPayload($company, $file);
                }
            });

            $companySummaries[] = [
                'id' => $companyId,
                'name' => (string) $company->name,
                'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                'in_transit_count' => 0,
                'draft_count' => 0,
                'running_count' => $cOpen,
                'open_lc_count' => $cOpen,
                'has_trade_portal' => true,
            ];
        }

        usort($companySummaries, fn (array $a, array $b): int => ($b['open_lc_count'] <=> $a['open_lc_count']) ?: strcmp($a['name'], $b['name']));

        return response()->json([
            'ok' => true,
            'selected_company_id' => $companyFilter > 0 ? $companyFilter : null,
            'can_create' => $tradeCompanies->isNotEmpty(),
            'total_count' => $totalCount,
            'open_count' => $openCount,
            'cleared_count' => $clearedCount,
            'discrepancy_count' => $discrepancyCount,
            'companies' => $companySummaries,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
        ]);
    }

    public function lcCreateOptions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('trade.lc')) {
            return $this->forbidden();
        }

        $companies = $this->tradeCompanies->for($user);
        $companyFilter = (int) $request->query('company_id', 0);

        if ($companyFilter > 0 && ! $companies->contains(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)) {
            return $this->notFound();
        }

        $company = $companyFilter > 0
            ? $companies->first(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)
            : $companies->first();

        $purchases = [];
        if ($company) {
            $purchases = $this->context->within($company, fn (): array => Purchase::query()
                ->with('supplier:id,name')
                ->whereDoesntHave('lcFile')
                ->where('status', '!=', Purchase::STATUS_CANCELLED)
                ->latest('id')
                ->limit(80)
                ->get()
                ->map(fn (Purchase $p): array => [
                    'id' => (int) $p->getKey(),
                    'purchase_number' => (string) $p->purchase_number,
                    'supplier_name' => (string) ($p->supplier?->name ?? __('No supplier')),
                    'purchase_date' => $p->purchase_date?->toDateString(),
                    'lc_number' => $p->lc_number,
                    'pi_number' => $p->pi_number,
                    'total_amount' => $this->decimal($p->total_amount ?? 0),
                ])->values()->all());
        }

        return response()->json([
            'ok' => true,
            'company_id' => $company ? (int) $company->getKey() : null,
            'company_name' => $company ? (string) $company->name : '',
            'currency' => $company ? strtoupper((string) ($company->currency ?: 'BDT')) : 'BDT',
            'companies' => $companies->map(fn (Company $c): array => [
                'id' => (int) $c->getKey(),
                'name' => (string) $c->name,
                'currency' => strtoupper((string) ($c->currency ?: 'BDT')),
            ])->values()->all(),
            'purchases' => $purchases,
            'stages' => $this->choiceList(LcFile::STAGES),
            'doc_statuses' => $this->choiceList(LcFile::DOC_STATUSES),
        ]);
    }

    public function lcStore(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company, User $user) use ($request): JsonResponse {
            try {
                $data = $request->validate([
                    'purchase_id' => ['required', 'integer'],
                    'stage' => ['nullable', 'string', Rule::in(array_keys(LcFile::STAGES))],
                    'doc_status' => ['nullable', 'string', Rule::in(array_keys(LcFile::DOC_STATUSES))],
                    'lc_number' => ['nullable', 'string', 'max:255'],
                    'lc_date' => ['nullable', 'date'],
                    'pi_number' => ['nullable', 'string', 'max:255'],
                    'pi_date' => ['nullable', 'date'],
                    'lc_bank' => ['nullable', 'string', 'max:1000'],
                    'lc_value_usd' => ['nullable', 'numeric', 'min:0'],
                    'vessel_name' => ['nullable', 'string', 'max:255'],
                    'carrier' => ['nullable', 'string', 'max:255'],
                    'bl_number' => ['nullable', 'string', 'max:255'],
                    'bl_date' => ['nullable', 'date'],
                    'container_number' => ['nullable', 'string', 'max:255'],
                    'etd' => ['nullable', 'date'],
                    'eta' => ['nullable', 'date'],
                    'note' => ['nullable', 'string', 'max:2000'],
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the LC file fields.'));
            }

            $purchase = Purchase::query()->find((int) $data['purchase_id']);
            if (! $purchase) {
                return $this->refused(__('Choose the purchase (PI) this LC is for.'));
            }
            if ($purchase->status === Purchase::STATUS_CANCELLED) {
                return $this->refused(__('Cancelled purchases cannot have an LC file.'));
            }

            $payload = array_filter($data, fn ($v, $k): bool => $k === 'purchase_id' || $v !== null, ARRAY_FILTER_USE_BOTH);
            $payload['stage'] ??= array_key_first(LcFile::STAGES);
            $payload['doc_status'] ??= array_key_first(LcFile::DOC_STATUSES);

            try {
                $created = $this->lcFileService->save(null, $payload);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Could not create LC file.'));
            }

            $fresh = $created->fresh()->load($this->lcDetailRelations());

            return response()->json([
                'ok' => true,
                'message' => __('LC file created.'),
                ...$this->lcDetailPayload($company, $user, $fresh),
            ], 201);
        });
    }

    public function lcShow(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company, User $user) use ($lcFile): JsonResponse {
            $record = LcFile::query()
                ->with($this->lcDetailRelations())
                ->findOrFail($lcFile);

            return response()->json(['ok' => true, ...$this->lcDetailPayload($company, $user, $record)]);
        });
    }

    public function lcUpdate(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company, User $user) use ($request, $lcFile): JsonResponse {
            $record = LcFile::query()->with(['purchase.supplier'])->findOrFail($lcFile);

            try {
                $data = $request->validate([
                    'lc_bank' => ['sometimes', 'nullable', 'string', 'max:1000'],
                    'lc_number' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'lc_date' => ['sometimes', 'nullable', 'date'],
                    'lc_value_usd' => ['sometimes', 'nullable', 'numeric', 'min:0'],
                    'margin_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
                    'margin_amount_bdt' => ['sometimes', 'nullable', 'numeric', 'min:0'],
                    'vessel_name' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'bl_number' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'bl_date' => ['sometimes', 'nullable', 'date'],
                    'container_number' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'etd' => ['sometimes', 'nullable', 'date'],
                    'eta' => ['sometimes', 'nullable', 'date'],
                    'doc_status' => ['sometimes', 'required', 'string', Rule::in(array_keys(LcFile::DOC_STATUSES))],
                    'stage' => ['sometimes', 'required', 'string', Rule::in(array_keys(LcFile::STAGES))],
                    'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the LC file fields.'));
            }

            $updates = array_intersect_key($data, array_flip(self::MOBILE_LC_EDIT_FIELDS));

            try {
                $saved = $this->lcFileService->save($record, $updates);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Could not update LC file.'));
            }

            $fresh = $saved->fresh()->load($this->lcDetailRelations());

            return response()->json([
                'ok' => true,
                'message' => __('LC file updated.'),
                ...$this->lcDetailPayload($company, $user, $fresh),
            ]);
        });
    }

    public function lcAttachmentUpload(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company, User $user) use ($request, $lcFile): JsonResponse {
            $record = LcFile::query()->findOrFail($lcFile);

            try {
                $data = $request->validate([
                    'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
                    'label' => ['nullable', 'string', 'max:150'],
                ]);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please upload a PDF, JPG or PNG file up to 10 MB.'));
            }

            $uploaded = $request->file('file');
            $bytes = $uploaded->get();
            if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > LcFileAttachment::MAX_BYTES) {
                return $this->refused(__('Please upload a PDF, JPG or PNG file up to 10 MB.'));
            }

            $ext = strtolower((string) ($uploaded->guessExtension() ?: $uploaded->getClientOriginalExtension() ?: 'pdf'));
            if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                return $this->refused(__('Only PDF, JPG and PNG files are allowed.'));
            }

            $originalName = Str::limit(trim((string) $uploaded->getClientOriginalName()) ?: ('lc-paper.'.$ext), 240, '');
            $mime = (string) ($uploaded->getMimeType() ?: ($ext === 'pdf' ? 'application/pdf' : 'image/jpeg'));
            $storedPath = $this->storage->putPrivate(
                $company,
                'lc-files/'.$record->getKey(),
                Str::uuid()->toString().'.'.$ext,
                $bytes,
            );

            LcFileAttachment::query()->create([
                'company_id' => $company->getKey(),
                'lc_file_id' => $record->getKey(),
                'uploaded_by' => $user->getKey(),
                'label' => filled($data['label'] ?? null) ? trim((string) $data['label']) : null,
                'filename' => $originalName,
                'mime' => $mime,
                'size' => strlen($bytes),
                'path' => $storedPath,
            ]);

            $fresh = $record->fresh()->load($this->lcDetailRelations());

            return response()->json([
                'ok' => true,
                'message' => __('LC paper uploaded.'),
                ...$this->lcDetailPayload($company, $user, $fresh),
            ], 201);
        });
    }

    public function lcAttachmentDownload(Request $request, int $company, int $lcFile, int $attachment): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company) use ($lcFile, $attachment): Response {
            $record = LcFile::query()->findOrFail($lcFile);
            $item = $record->attachments()->whereKey($attachment)->first();

            if (! $item) {
                return $this->notFound();
            }

            $bytes = $this->storage->readPrivate($item->path, $company);
            if ($bytes === null) {
                return $this->notFound();
            }

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $item->filename) ?: 'lc-paper';

            return response($bytes, 200, [
                'Content-Type' => $item->mime ?: 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
                'Cache-Control' => 'private, no-store',
            ]);
        });
    }

    public function lcNextStage(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company, User $user) use ($lcFile): JsonResponse {
            $record = LcFile::query()
                ->with($this->lcDetailRelations())
                ->findOrFail($lcFile);

            if ($record->nextStage() === null) {
                return $this->refused(__('This LC file is already at its final stage.'));
            }

            $this->lcFileService->nextStage($record);
            $fresh = $record->fresh()->load($this->lcDetailRelations());

            return response()->json(['ok' => true, ...$this->lcDetailPayload($company, $user, $fresh)]);
        });
    }

    public function lcPaper(Request $request, int $company, int $lcFile, string $document): Response
    {
        if (! array_key_exists($document, LcFile::DOCUMENTS)) {
            return $this->notFound();
        }

        return $this->inTradeCompany($request, $company, 'trade.lc', function () use ($lcFile, $document): Response {
            $record = LcFile::query()
                ->with(['purchase.supplier', 'purchase.company', 'purchase.items.product'])
                ->findOrFail($lcFile);

            $missing = $record->missingFor($document);
            if ($missing !== []) {
                $translated = array_values(array_map(fn (string $label): string => __($label), $missing));

                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => __('Missing required fields: :fields', ['fields' => implode(', ', $translated)]),
                    'missing' => $translated,
                ], 422);
            }

            $purchase = $record->purchase;
            $companyRecord = $purchase->company;
            $previousLocale = app()->getLocale();
            app()->setLocale('en');

            try {
                $bytes = Pdf::loadView('trade.lc.'.$document, [
                    'file' => $record,
                    'purchase' => $purchase,
                    'supplier' => $purchase->supplier,
                    'company' => $companyRecord,
                    'letterheadPath' => $this->settings->documentImagePath($companyRecord?->letterhead_path, $companyRecord),
                    'signaturePath' => $this->settings->documentImagePath($companyRecord?->signature_path, $companyRecord),
                    'supplierSignaturePath' => $this->settings->documentImagePath($purchase->supplier?->signature_path, $companyRecord),
                ])->setPaper('a4')->output();
            } finally {
                app()->setLocale($previousLocale);
            }

            $filename = Str::slug(LcFile::DOCUMENTS[$document].' '.($purchase->lc_number ?: $purchase->purchase_number)).'.pdf';

            return response($bytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        });
    }

    // ------------------------------------------------------------------ W5 Landed Cost

    public function landedCostShow(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', function (Company $company) use ($lcFile): JsonResponse {
            $record = LcFile::query()
                ->with(['purchase.supplier:id,name', 'purchase.items.product:id,name,cost_price', 'landedCostLines'])
                ->findOrFail($lcFile);

            return response()->json(['ok' => true, ...$this->landedCostPayload($company, $record)]);
        });
    }

    public function landedCostAddLine(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', function (Company $company) use ($request, $lcFile): JsonResponse {
            $record = LcFile::query()->findOrFail($lcFile);

            try {
                $this->landedCostService->addLine($record, $request->only(['kind', 'label', 'source', 'amount', 'paid_on', 'note']));
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Could not add cost line.'));
            }

            $fresh = $record->fresh()->load(['purchase.supplier:id,name', 'purchase.items.product:id,name,cost_price', 'landedCostLines']);

            return response()->json(['ok' => true, 'message' => __('Cost added'), ...$this->landedCostPayload($company, $fresh)]);
        });
    }

    public function landedCostDeleteLine(Request $request, int $company, int $lcFile, int $line): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', function (Company $company) use ($lcFile, $line): JsonResponse {
            $record = LcFile::query()->findOrFail($lcFile);
            $costLine = $record->landedCostLines()->whereKey($line)->first();

            if (! $costLine) {
                return $this->notFound();
            }

            $costLine->delete();
            $fresh = $record->fresh()->load(['purchase.supplier:id,name', 'purchase.items.product:id,name,cost_price', 'landedCostLines']);

            return response()->json(['ok' => true, 'message' => __('Cost removed'), ...$this->landedCostPayload($company, $fresh)]);
        });
    }

    public function landedCostApply(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', function (Company $company) use ($lcFile): JsonResponse {
            $record = LcFile::query()
                ->with(['purchase.items.product', 'landedCostLines'])
                ->findOrFail($lcFile);

            try {
                $changed = $this->landedCostService->applyToStock($record);
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('There is no landed cost to apply yet.'));
            }

            $fresh = $record->fresh()->load(['purchase.supplier:id,name', 'purchase.items.product:id,name,cost_price', 'landedCostLines']);

            return response()->json([
                'ok' => true,
                'changed_count' => $changed,
                'message' => __('Buying price updated for :count items', ['count' => $changed]),
                ...$this->landedCostPayload($company, $fresh),
            ]);
        });
    }

    // ------------------------------------------------------------------ W4 Shipments & Containers

    public function shipments(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('purchasing.view')) {
            return $this->forbidden();
        }

        $companyFilter = (int) $request->query('company_id', 0);
        $staffCompanies = $this->staffAccess->companiesFor($user);

        if ($companyFilter > 0 && ! $staffCompanies->contains(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)) {
            return $this->notFound();
        }

        $search = trim((string) $request->query('q', ''));
        $canUpdate = $user->hasPermission('purchasing.update');
        $shipments = [];
        $containers = [];

        foreach ($staffCompanies as $company) {
            if ($companyFilter > 0 && (int) $company->getKey() !== $companyFilter) {
                continue;
            }

            $this->context->within($company, function () use ($company, $search, &$shipments, &$containers): void {
                $shipRows = Shipment::query()
                    ->with(['purchase:id,purchase_number', 'container:id,container_number'])
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('tracking_number', 'like', '%'.$search.'%')
                        ->orWhere('carrier', 'like', '%'.$search.'%')
                        ->orWhereHas('purchase', fn (Builder $p) => $p->where('purchase_number', 'like', '%'.$search.'%'))))
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($shipRows as $shipment) {
                    $shipments[] = $this->shipmentRowPayload($company, $shipment);
                }

                $contRows = Container::query()
                    ->withCount('shipments')
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('container_number', 'like', '%'.$search.'%')
                        ->orWhere('shipping_line', 'like', '%'.$search.'%')
                        ->orWhere('origin', 'like', '%'.$search.'%')
                        ->orWhere('destination', 'like', '%'.$search.'%')))
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($contRows as $container) {
                    $containers[] = $this->containerRowPayload($company, $container);
                }
            });
        }

        return response()->json([
            'ok' => true,
            'selected_company_id' => $companyFilter > 0 ? $companyFilter : null,
            'can_update' => $canUpdate,
            'active_shipments_count' => count(array_filter($shipments, fn (array $s): bool => ! in_array($s['status'], ['received', 'cancelled'], true))),
            'active_containers_count' => count(array_filter($containers, fn (array $c): bool => ! in_array($c['status'], ['released', 'cancelled'], true))),
            'shipment_statuses' => $this->choiceList(Shipment::STATUSES),
            'container_statuses' => $this->choiceList(Container::STATUSES),
            'shipments' => array_slice($shipments, 0, self::LIST_LIMIT),
            'containers' => array_slice($containers, 0, self::LIST_LIMIT),
        ]);
    }

    public function shipmentStatus(Request $request, int $company, int $shipment): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company) use ($request, $shipment): JsonResponse {
            $status = (string) $request->input('status', '');
            if (! array_key_exists($status, Shipment::STATUSES)) {
                return $this->refused(__('Please select a valid shipment status.'));
            }

            $record = Shipment::query()->findOrFail($shipment);
            $updates = [
                'status' => $status,
                'received_at' => $status === 'received' && $record->received_at === null ? now()->toDateString() : $record->received_at,
            ];
            if ($request->has('carrier')) {
                $updates['carrier'] = filled($request->input('carrier')) ? trim((string) $request->input('carrier')) : null;
            }
            if ($request->has('estimated_arrival')) {
                $eta = $request->input('estimated_arrival');
                if (filled($eta) && strtotime((string) $eta) === false) {
                    return $this->refused(__('Please enter a valid ETA date.'));
                }
                $updates['estimated_arrival'] = filled($eta) ? (string) $eta : null;
            }
            $record->update($updates);

            return response()->json([
                'ok' => true,
                'shipment' => $this->shipmentRowPayload($company, $record->fresh()->load(['purchase:id,purchase_number', 'container:id,container_number'])),
            ]);
        });
    }

    public function containerStatus(Request $request, int $company, int $container): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', function (Company $company) use ($request, $container): JsonResponse {
            $status = (string) $request->input('status', '');
            if (! array_key_exists($status, Container::STATUSES)) {
                return $this->refused(__('Please select a valid container status.'));
            }

            $record = Container::query()->withCount('shipments')->findOrFail($container);
            $updates = [
                'status' => $status,
                'actual_arrival' => $status === 'arrived' && $record->actual_arrival === null ? now()->toDateString() : $record->actual_arrival,
            ];
            if ($request->has('shipping_line')) {
                $updates['shipping_line'] = filled($request->input('shipping_line')) ? trim((string) $request->input('shipping_line')) : null;
            }
            if ($request->has('estimated_arrival')) {
                $eta = $request->input('estimated_arrival');
                if (filled($eta) && strtotime((string) $eta) === false) {
                    return $this->refused(__('Please enter a valid ETA date.'));
                }
                $updates['estimated_arrival'] = filled($eta) ? (string) $eta : null;
            }
            $record->update($updates);

            return response()->json([
                'ok' => true,
                'container' => $this->containerRowPayload($company, $record->fresh()->loadCount('shipments')),
            ]);
        });
    }

    // ------------------------------------------------------------------ W6 Suppliers & Payments (Read-Only)

    public function suppliers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('purchasing.view')) {
            return $this->forbidden();
        }

        $companyFilter = (int) $request->query('company_id', 0);
        $staffCompanies = $this->staffAccess->companiesFor($user);

        if ($companyFilter > 0 && ! $staffCompanies->contains(fn (Company $c): bool => (int) $c->getKey() === $companyFilter)) {
            return $this->notFound();
        }

        $search = trim((string) $request->query('q', ''));
        $suppliers = [];
        $payments = [];
        $totalPayable = 0.0;

        foreach ($staffCompanies as $company) {
            if ($companyFilter > 0 && (int) $company->getKey() !== $companyFilter) {
                continue;
            }

            $this->context->within($company, function () use ($company, $search, &$suppliers, &$payments, &$totalPayable): void {
                $rows = Supplier::query()
                    ->where('is_active', true)
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('company_name', 'like', '%'.$search.'%')))
                    ->orderByDesc('current_balance')
                    ->orderBy('name')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $supplier) {
                    $bal = (float) ($supplier->current_balance ?? 0);
                    if ($bal > 0) {
                        $totalPayable += $bal;
                    }
                    $suppliers[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $supplier->getKey(),
                        'name' => (string) $supplier->name,
                        'company_label' => $supplier->company_name,
                        'phone' => $supplier->phone,
                        'email' => $supplier->email,
                        'balance' => $this->decimal($bal),
                    ];
                }

                $payRows = SupplierPayment::query()
                    ->with('supplier:id,name')
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('payment_number', 'like', '%'.$search.'%')
                        ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', '%'.$search.'%'))))
                    ->orderByDesc('payment_date')
                    ->orderByDesc('id')
                    ->limit(40)
                    ->get();

                foreach ($payRows as $payment) {
                    $payments[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $payment->getKey(),
                        'payment_number' => (string) $payment->payment_number,
                        'supplier_name' => (string) ($payment->supplier?->name ?? __('Supplier')),
                        'amount' => $this->decimal($payment->amount ?? 0),
                        'payment_date' => $payment->payment_date?->toDateString(),
                        'method' => __(SupplierPayment::METHODS[$payment->method] ?? ucfirst((string) $payment->method)),
                        'reference' => $payment->reference,
                    ];
                }
            });
        }

        usort($payments, fn (array $a, array $b): int => strcmp((string) ($b['payment_date'] ?? ''), (string) ($a['payment_date'] ?? '')));

        return response()->json([
            'ok' => true,
            'selected_company_id' => $companyFilter > 0 ? $companyFilter : null,
            'total_payable' => $this->decimal($totalPayable),
            'supplier_count' => count($suppliers),
            'suppliers' => array_slice($suppliers, 0, self::LIST_LIMIT),
            'payments' => array_slice($payments, 0, 50),
        ]);
    }

    // ------------------------------------------------------------------ Payload Builders

    /** @return list<string> */
    protected function importDetailRelations(): array
    {
        return [
            'supplier:id,name,phone',
            'warehouse:id,name',
            'items.product:id,name,sku',
            'shipments.container:id,container_number',
            'statusTransitions.changedBy:id,name',
            'lcFile',
            'attachments.uploader:id,name',
        ];
    }

    /** @return list<string> */
    protected function lcDetailRelations(): array
    {
        return [
            'purchase.supplier',
            'purchase.company',
            'purchase.items.product',
            'attachments.uploader:id,name',
        ];
    }

    /** @return array<string, mixed> */
    protected function importRowPayload(Company $company, Purchase $purchase): array
    {
        $status = (string) $purchase->status;
        $flow = $purchase->flow();
        $flowIndex = array_search($status, $flow, true);
        $stepIndex = $flowIndex === false ? 0 : ($flowIndex + 1);
        $totalSteps = count($flow);
        $progress = $stepIndex > 0 ? (int) round(($stepIndex / $totalSteps) * 100) : 0;

        return [
            ...$this->companyKeys($company),
            'id' => (int) $purchase->getKey(),
            'purchase_number' => (string) $purchase->purchase_number,
            'supplier_name' => (string) ($purchase->supplier?->name ?? __('No supplier')),
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'status' => $status,
            'status_label' => __(Purchase::STATUSES[$status] ?? ucfirst($status)),
            'step_index' => $stepIndex,
            'total_steps' => $totalSteps,
            'progress_percent' => $progress,
            'in_transit' => in_array($status, self::IN_TRANSIT_STATUSES, true),
            'at_port' => in_array($status, self::AT_PORT_STATUSES, true),
            'port_of_loading' => $purchase->port_of_loading,
            'port_of_discharge' => $purchase->port_of_discharge,
            'lc_number' => $purchase->lc_number,
            'lc_file_id' => $purchase->lcFile ? (int) $purchase->lcFile->getKey() : null,
            'lc_stage' => $purchase->lcFile?->stage,
            'lc_stage_label' => $purchase->lcFile ? LcFile::stageLabel($purchase->lcFile->stage) : null,
            'items_count' => (int) ($purchase->items_count ?? $purchase->items->count()),
            'total_amount' => $this->decimal($purchase->total_amount ?? 0),
            'due_amount' => $this->decimal($purchase->due_amount ?? 0),
            // Late / stuck at the port (App\Ims\Warehouse\ImportAlerts).
            ...ImportAlerts::for($purchase),
        ];
    }

    /** @return array<string, mixed> */
    protected function importDetailPayload(Company $company, User $user, Purchase $purchase): array
    {
        $status = (string) $purchase->status;
        $canUpdate = $user->hasPermission('purchasing.update');
        $allowed = $canUpdate ? ($purchase->transitions()[$status] ?? []) : [];
        $nextKey = $canUpdate ? $purchase->nextStatus() : null;
        $canCancel = $canUpdate && ! in_array($status, [Purchase::STATUS_RECEIVED, Purchase::STATUS_CANCELLED], true);
        $flow = $purchase->flow();
        $flowIndex = array_search($status, $flow, true);
        $stepIndex = $flowIndex === false ? 0 : ($flowIndex + 1);
        $totalSteps = count($flow);
        $progress = $stepIndex > 0 ? (int) round(($stepIndex / $totalSteps) * 100) : 0;

        $firstShipment = $purchase->shipments->first();
        $lcFile = $purchase->lcFile;
        $tradeOpen = $user->hasPermission('trade.lc') && $company->tradePortalIsOn();
        $showLc = $lcFile !== null && $tradeOpen;

        /** @var array<string, PurchaseStatusTransition> $latestByStep */
        $latestByStep = [];
        foreach ($purchase->statusTransitions->sortBy('id') as $transition) {
            $latestByStep[(string) $transition->to_status] = $transition;
        }

        return [
            ...$this->companyKeys($company),
            ...ImportAlerts::for($purchase),
            'id' => (int) $purchase->getKey(),
            'purchase_number' => (string) $purchase->purchase_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'supplier_name' => (string) ($purchase->supplier?->name ?? __('No supplier')),
            'supplier_phone' => $purchase->supplier?->phone,
            'warehouse_name' => $purchase->warehouse?->name,
            'status' => $status,
            'status_label' => __(Purchase::STATUSES[$status] ?? ucfirst($status)),
            'step_index' => $stepIndex,
            'total_steps' => $totalSteps,
            'progress_percent' => $progress,
            'transport_mode' => (string) ($purchase->transport_mode ?: Purchase::MODE_SEA),
            'transport_mode_label' => __(Purchase::TRANSPORT_MODES[$purchase->transport_mode ?: Purchase::MODE_SEA] ?? 'By sea'),
            'transport_modes' => $this->choiceList(Purchase::TRANSPORT_MODES),
            'can_change_mode' => $canUpdate && $purchase->canChangeTransportMode(),
            'payment_method_summary' => $purchase->payment_method_summary,
            'payment_route' => $this->paymentRoute($purchase),
            'attachments' => $purchase->attachments
                ->sortByDesc('id')
                ->values()
                ->map(fn (PurchaseAttachment $a): array => [
                    'id' => (int) $a->getKey(),
                    'kind' => (string) $a->kind,
                    'kind_label' => PurchaseAttachment::kindLabel($a->kind),
                    'label' => $a->label,
                    'filename' => (string) $a->filename,
                    'mime' => (string) $a->mime,
                    'size' => (int) $a->size,
                    'from_email' => $a->email_attachment_id !== null,
                    'uploaded_by' => $a->uploader?->name,
                    'created_at' => $a->created_at?->toDateTimeString(),
                ])->all(),
            'country_of_origin' => $purchase->country_of_origin,
            'port_of_loading' => $purchase->port_of_loading,
            'port_of_discharge' => $purchase->port_of_discharge,
            'delivery_terms' => $purchase->delivery_terms,
            'lc_number' => $purchase->lc_number,
            'note' => $purchase->note,
            'subtotal' => $this->decimal($purchase->subtotal ?? 0),
            'china_to_bd_costs' => $this->decimal($purchase->chinaToBdCostTotal()),
            'total_amount' => $this->decimal($purchase->total_amount ?? 0),
            'paid_amount' => $this->decimal($purchase->paid_amount ?? 0),
            'due_amount' => $this->decimal($purchase->due_amount ?? 0),
            'can_update' => $canUpdate,
            'can_edit_logistics' => $canUpdate && $status !== Purchase::STATUS_CANCELLED,
            'can_edit_lc' => $showLc,
            'can_create_lc' => $lcFile === null && $tradeOpen && $status !== Purchase::STATUS_CANCELLED,
            'can_cancel' => $canCancel,
            'next_status' => $nextKey !== null ? [
                'key' => $nextKey,
                'label' => __(Purchase::STATUSES[$nextKey] ?? ucfirst($nextKey)),
            ] : null,
            'allowed_transitions' => array_values(array_map(fn (string $s): array => [
                'key' => $s,
                'label' => __(Purchase::STATUSES[$s] ?? ucfirst($s)),
            ], $allowed)),
            'shipment_statuses' => $this->choiceList(Shipment::STATUSES),
            'flow' => array_values(array_map(function (string $step, int $idx) use ($flowIndex, $latestByStep): array {
                $t = $latestByStep[$step] ?? null;

                return [
                    'step_number' => $idx + 1,
                    'key' => $step,
                    'label' => __(Purchase::STATUSES[$step] ?? ucfirst($step)),
                    'done' => $flowIndex !== false && $idx <= $flowIndex,
                    'current' => $flowIndex !== false && $idx === $flowIndex,
                    'changed_by' => $t?->changedBy?->name,
                    'changed_at' => $t?->created_at?->toDateTimeString(),
                    'note' => $t?->note,
                    // Which papers belong to this step (PI, LC / TT, factory documents, PL).
                    'papers' => self::STEP_PAPERS[$step] ?? [],
                ];
            }, $flow, array_keys($flow))),
            'history' => $purchase->statusTransitions
                ->sortByDesc('id')
                ->values()
                ->map(fn (PurchaseStatusTransition $t): array => [
                    'id' => (int) $t->getKey(),
                    'from_status' => $t->from_status,
                    'from_label' => $t->from_status ? __(Purchase::STATUSES[$t->from_status] ?? ucfirst($t->from_status)) : null,
                    'to_status' => (string) $t->to_status,
                    'to_label' => __(Purchase::STATUSES[$t->to_status] ?? ucfirst((string) $t->to_status)),
                    'note' => $t->note,
                    'changed_by' => $t->changedBy?->name,
                    'created_at' => $t->created_at?->toDateTimeString(),
                ])->all(),
            'documents' => array_values(array_map(function (string $type) use ($purchase): array {
                $missing = $this->purchaseDocumentMissingReason($purchase, $type);
                $titles = ['pi' => __('Proforma Invoice (PI)'), 'ci' => __('Commercial Invoice (CI)'), 'pl' => __('Packing List (PL)')];
                $numCol = "{$type}_number";

                return [
                    'type' => $type,
                    'title' => $titles[$type],
                    'number' => $purchase->{$numCol},
                    'ready' => $missing === null,
                    'missing_reason' => $missing,
                ];
            }, self::PURCHASE_DOC_TYPES)),
            'items' => $purchase->items->map(fn (PurchaseItem $item): array => [
                'id' => (int) $item->getKey(),
                'name' => (string) ($item->product?->name ?? __('Product')),
                'sku' => $item->product?->sku,
                'quantity' => (int) $item->quantity,
                'unit_cost' => $this->decimal($item->unit_cost ?? 0),
                'landed_unit_cost' => $this->decimal($item->landed_unit_cost ?? $item->unit_cost ?? 0),
            ])->values()->all(),
            'shipments' => $purchase->shipments->map(fn (Shipment $s): array => [
                'id' => (int) $s->getKey(),
                'tracking_number' => (string) $s->tracking_number,
                'carrier' => $s->carrier,
                'transport_mode' => $s->transport_mode,
                'container_id' => $s->container_id ? (int) $s->container_id : null,
                'container_number' => $s->container?->container_number,
                'status' => (string) $s->status,
                'status_label' => __(Shipment::STATUSES[$s->status] ?? ucfirst((string) $s->status)),
                'shipped_at' => $s->shipped_at?->toDateString(),
                'estimated_arrival' => $s->estimated_arrival?->toDateString(),
                'received_at' => $s->received_at?->toDateString(),
                'notes' => $s->notes,
            ])->values()->all(),
            'lc_file' => $showLc ? [
                'id' => (int) $lcFile->getKey(),
                'lc_number' => $purchase->lc_number,
                'stage' => (string) $lcFile->stage,
                'stage_label' => LcFile::stageLabel($lcFile->stage),
                'doc_status' => (string) $lcFile->doc_status,
                'doc_status_label' => LcFile::docStatusLabel($lcFile->doc_status),
                'lc_bank' => $lcFile->lc_bank,
                'lc_value_usd' => $this->decimal($lcFile->lcValue()),
                'carrier' => $lcFile->carrier,
                'vessel_name' => $lcFile->vessel_name,
                'bl_number' => $lcFile->bl_number,
                'bl_date' => $lcFile->bl_date?->toDateString(),
                'container_number' => $lcFile->container_number,
                'etd' => $lcFile->etd?->toDateString(),
                'eta' => $lcFile->eta?->toDateString(),
                'can_landed_cost' => $user->hasPermission('trade.landed_cost'),
            ] : null,
        ];
    }

    /**
     * "lc" when the purchase has an LC file or its Payment Method says LC, "tt" when it says TT,
     * else null (not chosen yet). The Payment Method stays a free text, as on the web.
     */
    protected function paymentRoute(Purchase $purchase): ?string
    {
        $text = (string) $purchase->payment_method_summary;

        return match (true) {
            $purchase->lcFile !== null, (bool) preg_match('/\bL\/?C\b/i', $text) => 'lc',
            (bool) preg_match('/\bT\/?T\b/i', $text) => 'tt',
            default => null,
        };
    }

    /** @return array<string, mixed> */
    protected function lcRowPayload(Company $company, LcFile $file): array
    {
        $keys = array_keys(LcFile::STAGES);
        $idx = array_search($file->stage, $keys, true);
        $step = $idx === false ? 1 : ($idx + 1);
        $total = count($keys);

        return [
            ...$this->companyKeys($company),
            'id' => (int) $file->getKey(),
            'purchase_id' => (int) $file->purchase_id,
            'purchase_number' => (string) ($file->purchase?->purchase_number ?? ''),
            'lc_number' => $file->purchase?->lc_number,
            'supplier_name' => (string) ($file->purchase?->supplier?->name ?? __('No supplier')),
            'stage' => (string) $file->stage,
            'stage_label' => LcFile::stageLabel($file->stage),
            'step_index' => $step,
            'total_steps' => $total,
            'doc_status' => (string) $file->doc_status,
            'doc_status_label' => LcFile::docStatusLabel($file->doc_status),
            'lc_bank' => $file->lc_bank,
            'lc_value_usd' => $this->decimal($file->lcValue()),
            'vessel_name' => $file->vessel_name,
            'eta' => $file->eta?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    protected function lcDetailPayload(Company $company, User $user, LcFile $file): array
    {
        $keys = array_keys(LcFile::STAGES);
        $idx = array_search($file->stage, $keys, true);
        $nextKey = $file->nextStage();

        $papers = [];
        foreach (LcFile::DOCUMENTS as $key => $title) {
            $missing = array_values(array_map(fn (string $label): string => __($label), $file->missingFor($key)));
            $papers[] = [
                'key' => $key,
                'title' => __($title),
                'ready' => $missing === [],
                'missing' => $missing,
            ];
        }

        $attachments = $file->relationLoaded('attachments')
            ? $file->attachments->map(fn (LcFileAttachment $a): array => [
                'id' => (int) $a->getKey(),
                'label' => $a->label,
                'filename' => (string) $a->filename,
                'mime' => (string) $a->mime,
                'size' => (int) $a->size,
                'uploaded_by' => $a->uploader?->name,
                'created_at' => $a->created_at?->toDateTimeString(),
            ])->values()->all()
            : [];

        return [
            ...$this->companyKeys($company),
            'id' => (int) $file->getKey(),
            'purchase_id' => (int) $file->purchase_id,
            'purchase_number' => (string) ($file->purchase?->purchase_number ?? ''),
            'lc_number' => $file->purchase?->lc_number,
            'lc_date' => $file->purchase?->lc_date?->toDateString(),
            'pi_number' => $file->purchase?->pi_number,
            'supplier_name' => (string) ($file->purchase?->supplier?->name ?? __('No supplier')),
            'stage' => (string) $file->stage,
            'stage_label' => LcFile::stageLabel($file->stage),
            'doc_status' => (string) $file->doc_status,
            'doc_status_label' => LcFile::docStatusLabel($file->doc_status),
            'next_stage' => $nextKey !== null ? [
                'key' => $nextKey,
                'label' => LcFile::stageLabel($nextKey),
            ] : null,
            'stages' => array_values(array_map(fn (string $key, int $i): array => [
                'step_number' => $i + 1,
                'key' => $key,
                'label' => LcFile::stageLabel($key),
                'done' => $idx !== false && $i <= $idx,
                'current' => $idx !== false && $i === $idx,
            ], $keys, array_keys($keys))),
            'lc_bank' => $file->lc_bank,
            'lc_value_usd' => $this->decimal($file->lcValue()),
            'margin_percent' => $file->margin_percent !== null ? $this->decimal($file->margin_percent) : null,
            'margin_amount_bdt' => $file->margin_amount_bdt !== null ? $this->decimal($file->margin_amount_bdt) : null,
            'insurer_name' => $file->insurer_name,
            'cover_note_number' => $file->cover_note_number,
            'psi_agency' => $file->psi_agency,
            'carrier' => $file->carrier,
            'vessel_name' => $file->vessel_name,
            'port_of_shipment' => $file->port_of_shipment ?: $file->purchase?->port_of_loading,
            'port_of_discharge' => $file->purchase?->port_of_discharge,
            'bl_number' => $file->bl_number,
            'bl_date' => $file->bl_date?->toDateString(),
            'container_number' => $file->container_number,
            'etd' => $file->etd?->toDateString(),
            'eta' => $file->eta?->toDateString(),
            'note' => $file->note,
            'can_edit' => $user->hasPermission('trade.lc'),
            'can_landed_cost' => $user->hasPermission('trade.landed_cost'),
            'landed_cost_applied_at' => $file->landed_cost_applied_at?->toDateTimeString(),
            'stage_options' => $this->choiceList(LcFile::STAGES),
            'doc_status_options' => $this->choiceList(LcFile::DOC_STATUSES),
            'papers' => $papers,
            'attachments' => $attachments,
        ];
    }

    /** @return array<string, mixed> */
    protected function landedCostPayload(Company $company, LcFile $file): array
    {
        $sheet = $this->landedCostService->worksheet($file);

        return [
            ...$this->companyKeys($company),
            'lc_file_id' => (int) $file->getKey(),
            'purchase_number' => (string) ($file->purchase?->purchase_number ?? ''),
            'lc_number' => $file->purchase?->lc_number,
            'supplier_name' => (string) ($file->purchase?->supplier?->name ?? __('No supplier')),
            'rate' => $sheet['rate'] !== null ? number_format($sheet['rate'], 4, '.', '') : null,
            'goods_usd' => $this->decimal($sheet['goods_usd']),
            'goods_bdt' => $this->decimal($sheet['goods_bdt']),
            'goods_from' => $sheet['goods_from'],
            'costs' => $this->decimal($sheet['costs']),
            'total' => $this->decimal($sheet['total']),
            'quantity' => $sheet['quantity'],
            'per_unit' => $this->decimal($sheet['per_unit']),
            'applied_at' => $file->landed_cost_applied_at?->toDateTimeString(),
            'can_apply' => $sheet['total'] > 0 && $sheet['quantity'] > 0,
            'lines' => array_values(array_map(fn (LandedCostLine $line): array => [
                'id' => (int) $line->getKey(),
                'kind' => (string) $line->kind,
                'label' => $line->displayLabel(),
                'source' => (string) $line->source,
                'source_label' => LandedCostLine::sourceLabel($line->source),
                'amount' => $this->decimal($line->amount ?? 0),
                'paid_on' => $line->paid_on?->toDateString(),
                'note' => $line->note,
            ], $sheet['lines'])),
            'items' => array_values(array_map(fn (array $row): array => [
                'product' => (string) $row['product'],
                'quantity' => (int) $row['quantity'],
                'share' => $this->decimal($row['share']),
                'landed_total' => $this->decimal($row['landed_total']),
                'landed_unit' => $this->decimal($row['landed_unit']),
                'current_cost' => $this->decimal($row['current_cost']),
            ], $sheet['items'])),
            'kind_options' => array_values(array_map(fn (string $key, array $meta): array => [
                'key' => $key,
                'label' => __($meta[0]),
                'default_source' => $meta[1],
            ], array_keys(LandedCostLine::KINDS), array_values(LandedCostLine::KINDS))),
            'source_options' => $this->choiceList(LandedCostLine::SOURCES),
        ];
    }

    /** @return array<string, mixed> */
    protected function shipmentRowPayload(Company $company, Shipment $shipment): array
    {
        return [
            ...$this->companyKeys($company),
            'id' => (int) $shipment->getKey(),
            'tracking_number' => (string) $shipment->tracking_number,
            'carrier' => $shipment->carrier,
            'transport_mode' => (string) ($shipment->transport_mode ?: 'sea'),
            'status' => (string) $shipment->status,
            'status_label' => __(Shipment::STATUSES[$shipment->status] ?? ucfirst((string) $shipment->status)),
            'purchase_id' => $shipment->purchase_id ? (int) $shipment->purchase_id : null,
            'purchase_number' => $shipment->purchase?->purchase_number,
            'container_number' => $shipment->container?->container_number,
            'shipped_at' => $shipment->shipped_at?->toDateString(),
            'estimated_arrival' => $shipment->estimated_arrival?->toDateString(),
            'received_at' => $shipment->received_at?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    protected function containerRowPayload(Company $company, Container $container): array
    {
        return [
            ...$this->companyKeys($company),
            'id' => (int) $container->getKey(),
            'container_number' => (string) $container->container_number,
            'shipping_line' => $container->shipping_line,
            'origin' => $container->origin,
            'destination' => $container->destination,
            'status' => (string) $container->status,
            'status_label' => __(Container::STATUSES[$container->status] ?? ucfirst((string) $container->status)),
            'shipments_count' => (int) ($container->shipments_count ?? 0),
            'estimated_departure' => $container->estimated_departure?->toDateString(),
            'estimated_arrival' => $container->estimated_arrival?->toDateString(),
            'actual_arrival' => $container->actual_arrival?->toDateString(),
        ];
    }

    protected function purchaseDocumentMissingReason(Purchase $purchase, string $type): ?string
    {
        if (! $purchase->supplier_id || $purchase->items->isEmpty()) {
            return __('Add a supplier and at least one item first.');
        }

        if (in_array($type, ['ci', 'pl'], true) && ! $purchase->hasShippingDetailsForDocuments()) {
            return __('Fill in Delivery Terms, Port of Loading, and Port of Discharge first.');
        }

        return null;
    }

    // ------------------------------------------------------------------ Helpers

    /** @param  callable(Company, User): Response  $read */
    protected function inStaffCompany(Request $request, int $companyId, string $permission, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return $this->notFound();
        }

        return $this->context->within($company, fn (): Response => $read($company, $user));
    }

    /** @param  callable(Company, User): Response  $read */
    protected function inTradeCompany(Request $request, int $companyId, string $permission, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        $company = $this->tradeCompanies->for($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return $this->notFound();
        }

        return $this->context->within($company, fn (): Response => $read($company, $user));
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    /** @param  array<string, string>  $map */
    protected function choiceList(array $map): array
    {
        return array_values(array_map(fn (string $key, string $label): array => [
            'key' => $key,
            'label' => __($label),
        ], array_keys($map), array_values($map)));
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }

    protected function refused(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
