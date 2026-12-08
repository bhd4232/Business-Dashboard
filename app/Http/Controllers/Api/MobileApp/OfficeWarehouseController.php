<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Container;
use App\Models\LandedCostLine;
use App\Models\LcFile;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseStatusTransition;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\LandedCostService;
use App\Services\LcFileService;
use App\Services\MobileAppStaffAccess;
use App\Services\PurchaseWorkflowService;
use App\Services\TradePortalCompanies;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Warehouse Center & China-to-BD Import Journey API for the mobile app
 * (docs/mobile-app/WAREHOUSE-PLAN.md, W1–W6).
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
        Purchase::STATUS_IN_TRANSIT_TO_WAREHOUSE,
        Purchase::STATUS_WAREHOUSE_UNLOADED,
    ];

    public const AT_PORT_STATUSES = [
        Purchase::STATUS_CHITTAGONG_ARRIVED,
        Purchase::STATUS_CHITTAGONG_UNLOADED,
    ];

    public const PURCHASE_DOC_TYPES = ['pi', 'ci', 'pl'];

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected TradePortalCompanies $tradeCompanies,
        protected CompanyContext $context,
        protected PurchaseWorkflowService $purchaseWorkflow,
        protected LcFileService $lcFileService,
        protected LandedCostService $landedCostService,
        protected CompanySettingsService $settings,
    ) {}

    // ------------------------------------------------------------------ W1 Home

    public function home(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        $canImports = $user->hasPermission('purchasing.view');
        $canStock = $user->hasPermission('inventory.view');
        $canLc = $user->hasPermission('trade.lc');
        $canLandedCost = $user->hasPermission('trade.landed_cost');

        if (! $canImports && ! $canStock && ! $canLc) {
            return $this->forbidden();
        }

        $inTransitCount = 0;
        $atPortCount = 0;
        $openLcCount = 0;
        $stockItemsCount = 0;
        $lowStockCount = 0;
        $activeShipmentsCount = 0;
        $activeImports = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use (
                $company,
                $canImports,
                $canStock,
                &$inTransitCount,
                &$atPortCount,
                &$stockItemsCount,
                &$lowStockCount,
                &$activeShipmentsCount,
                &$activeImports,
            ): void {
                if ($canImports) {
                    $inTransitCount += Purchase::query()->whereIn('status', self::IN_TRANSIT_STATUSES)->count();
                    $atPortCount += Purchase::query()->whereIn('status', self::AT_PORT_STATUSES)->count();
                    $activeShipmentsCount += Shipment::query()->whereNotIn('status', ['received', 'cancelled'])->count();

                    $rows = Purchase::query()
                        ->with(['supplier:id,name', 'lcFile:id,purchase_id,stage'])
                        ->withCount('items')
                        ->whereIn('status', self::IN_TRANSIT_STATUSES)
                        ->orderByDesc('purchase_date')
                        ->orderByDesc('id')
                        ->limit(5)
                        ->get();

                    foreach ($rows as $purchase) {
                        $activeImports[] = $this->importRowPayload($company, $purchase);
                    }
                }

                if ($canStock) {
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
            });
        }

        if ($canLc) {
            foreach ($this->tradeCompanies->for($user) as $company) {
                $this->context->within($company, function () use (&$openLcCount): void {
                    $openLcCount += LcFile::query()->where('stage', '!=', 'cleared')->count();
                });
            }
        }

        usort($activeImports, fn (array $a, array $b): int => ($b['at_port'] <=> $a['at_port']) ?: strcmp((string) ($b['purchase_date'] ?? ''), (string) ($a['purchase_date'] ?? '')));

        return response()->json([
            'ok' => true,
            'in_transit_count' => $inTransitCount,
            'at_port_count' => $atPortCount,
            'open_lc_count' => $openLcCount,
            'stock_items_count' => $stockItemsCount,
            'low_stock_count' => $lowStockCount,
            'active_shipments_count' => $activeShipmentsCount,
            'can_imports' => $canImports,
            'can_lc' => $canLc,
            'can_landed_cost' => $canLandedCost,
            'can_shipments' => $canImports,
            'can_stock' => $canStock,
            'can_suppliers' => $canImports,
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

        $filter = (string) $request->query('filter', 'in_transit');
        $search = trim((string) $request->query('q', ''));

        $items = [];
        $totalCount = 0;
        $inTransitCount = 0;
        $atPortCount = 0;
        $receivedCount = 0;

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use (
                $company,
                $filter,
                $search,
                &$items,
                &$totalCount,
                &$inTransitCount,
                &$atPortCount,
                &$receivedCount,
            ): void {
                $totalCount += Purchase::query()->count();
                $inTransitCount += Purchase::query()->whereIn('status', self::IN_TRANSIT_STATUSES)->count();
                $atPortCount += Purchase::query()->whereIn('status', self::AT_PORT_STATUSES)->count();
                $receivedCount += Purchase::query()->where('status', Purchase::STATUS_RECEIVED)->count();

                $rows = Purchase::query()
                    ->with(['supplier:id,name', 'lcFile:id,purchase_id,stage'])
                    ->withCount('items')
                    ->when($filter === 'in_transit', fn (Builder $q) => $q->whereIn('status', self::IN_TRANSIT_STATUSES))
                    ->when($filter === 'at_port', fn (Builder $q) => $q->whereIn('status', self::AT_PORT_STATUSES))
                    ->when($filter === 'received', fn (Builder $q) => $q->where('status', Purchase::STATUS_RECEIVED))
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
        }

        usort($items, fn (array $a, array $b): int => ($b['in_transit'] <=> $a['in_transit']) ?: strcmp((string) ($b['purchase_date'] ?? ''), (string) ($a['purchase_date'] ?? '')));

        return response()->json([
            'ok' => true,
            'total_count' => $totalCount,
            'in_transit_count' => $inTransitCount,
            'at_port_count' => $atPortCount,
            'received_count' => $receivedCount,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
        ]);
    }

    public function importShow(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.view', function (Company $company, User $user) use ($purchase): JsonResponse {
            $record = Purchase::query()
                ->with([
                    'supplier:id,name,phone',
                    'warehouse:id,name',
                    'items.product:id,name,sku',
                    'shipments.container:id,container_number',
                    'statusTransitions.changedBy:id,name',
                    'lcFile',
                ])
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

            $fresh = $record->fresh()->load([
                'supplier:id,name,phone',
                'warehouse:id,name',
                'items.product:id,name,sku',
                'shipments.container:id,container_number',
                'statusTransitions.changedBy:id,name',
                'lcFile',
            ]);

            return response()->json(['ok' => true, ...$this->importDetailPayload($company, $user, $fresh)]);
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

    // ------------------------------------------------------------------ W3 LC Files

    public function lcFiles(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('trade.lc')) {
            return $this->forbidden();
        }

        $stageFilter = trim((string) $request->query('stage', ''));
        $search = trim((string) $request->query('q', ''));

        $items = [];
        $totalCount = 0;
        $openCount = 0;
        $clearedCount = 0;
        $discrepancyCount = 0;

        foreach ($this->tradeCompanies->for($user) as $company) {
            $this->context->within($company, function () use (
                $company,
                $stageFilter,
                $search,
                &$items,
                &$totalCount,
                &$openCount,
                &$clearedCount,
                &$discrepancyCount,
            ): void {
                $totalCount += LcFile::query()->count();
                $openCount += LcFile::query()->where('stage', '!=', 'cleared')->count();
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
        }

        return response()->json([
            'ok' => true,
            'total_count' => $totalCount,
            'open_count' => $openCount,
            'cleared_count' => $clearedCount,
            'discrepancy_count' => $discrepancyCount,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
        ]);
    }

    public function lcShow(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company, User $user) use ($lcFile): JsonResponse {
            $record = LcFile::query()
                ->with(['purchase.supplier', 'purchase.company', 'purchase.items.product'])
                ->findOrFail($lcFile);

            return response()->json(['ok' => true, ...$this->lcDetailPayload($company, $user, $record)]);
        });
    }

    public function lcNextStage(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company, User $user) use ($lcFile): JsonResponse {
            $record = LcFile::query()
                ->with(['purchase.supplier', 'purchase.company', 'purchase.items.product'])
                ->findOrFail($lcFile);

            if ($record->nextStage() === null) {
                return $this->refused(__('This LC file is already at its final stage.'));
            }

            $this->lcFileService->nextStage($record);
            $fresh = $record->fresh()->load(['purchase.supplier', 'purchase.company', 'purchase.items.product']);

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

        $search = trim((string) $request->query('q', ''));
        $canUpdate = $user->hasPermission('purchasing.update');
        $shipments = [];
        $containers = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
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
            $record->update([
                'status' => $status,
                'received_at' => $status === 'received' && $record->received_at === null ? now()->toDateString() : $record->received_at,
            ]);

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
            $record->update([
                'status' => $status,
                'actual_arrival' => $status === 'arrived' && $record->actual_arrival === null ? now()->toDateString() : $record->actual_arrival,
            ]);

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

        $search = trim((string) $request->query('q', ''));
        $suppliers = [];
        $payments = [];
        $totalPayable = 0.0;

        foreach ($this->staffAccess->companiesFor($user) as $company) {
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
            'total_payable' => $this->decimal($totalPayable),
            'supplier_count' => count($suppliers),
            'suppliers' => array_slice($suppliers, 0, self::LIST_LIMIT),
            'payments' => array_slice($payments, 0, 50),
        ]);
    }

    // ------------------------------------------------------------------ Payload Builders

    /** @return array<string, mixed> */
    protected function importRowPayload(Company $company, Purchase $purchase): array
    {
        $status = (string) $purchase->status;
        $flowIndex = array_search($status, Purchase::FLOW, true);
        $stepIndex = $flowIndex === false ? 0 : ($flowIndex + 1);
        $totalSteps = count(Purchase::FLOW);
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
        ];
    }

    /** @return array<string, mixed> */
    protected function importDetailPayload(Company $company, User $user, Purchase $purchase): array
    {
        $status = (string) $purchase->status;
        $canUpdate = $user->hasPermission('purchasing.update');
        $allowed = $canUpdate ? (Purchase::TRANSITIONS[$status] ?? []) : [];
        $nextKey = $canUpdate ? $purchase->nextStatus() : null;
        $canCancel = $canUpdate && ! in_array($status, [Purchase::STATUS_RECEIVED, Purchase::STATUS_CANCELLED], true);
        $flowIndex = array_search($status, Purchase::FLOW, true);
        $stepIndex = $flowIndex === false ? 0 : ($flowIndex + 1);
        $totalSteps = count(Purchase::FLOW);
        $progress = $stepIndex > 0 ? (int) round(($stepIndex / $totalSteps) * 100) : 0;

        $firstShipment = $purchase->shipments->first();
        $lcFile = $purchase->lcFile;
        $showLc = $lcFile !== null && $user->hasPermission('trade.lc') && $company->tradePortalIsOn();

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
            'step_index' => $stepIndex,
            'total_steps' => $totalSteps,
            'progress_percent' => $progress,
            'transport_mode' => (string) ($firstShipment?->transport_mode ?: 'sea'),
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
            'can_cancel' => $canCancel,
            'next_status' => $nextKey !== null ? [
                'key' => $nextKey,
                'label' => __(Purchase::STATUSES[$nextKey] ?? ucfirst($nextKey)),
            ] : null,
            'allowed_transitions' => array_values(array_map(fn (string $s): array => [
                'key' => $s,
                'label' => __(Purchase::STATUSES[$s] ?? ucfirst($s)),
            ], $allowed)),
            'flow' => array_values(array_map(fn (string $step, int $idx): array => [
                'step_number' => $idx + 1,
                'key' => $step,
                'label' => __(Purchase::STATUSES[$step] ?? ucfirst($step)),
                'done' => $flowIndex !== false && $idx <= $flowIndex,
                'current' => $flowIndex !== false && $idx === $flowIndex,
            ], Purchase::FLOW, array_keys(Purchase::FLOW))),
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
                'container_number' => $s->container?->container_number,
                'status' => (string) $s->status,
                'status_label' => __(Shipment::STATUSES[$s->status] ?? ucfirst((string) $s->status)),
                'shipped_at' => $s->shipped_at?->toDateString(),
                'estimated_arrival' => $s->estimated_arrival?->toDateString(),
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
                'vessel_name' => $lcFile->vessel_name,
                'bl_number' => $lcFile->bl_number,
                'eta' => $lcFile->eta?->toDateString(),
                'can_landed_cost' => $user->hasPermission('trade.landed_cost'),
            ] : null,
        ];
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
            'container_number' => $file->container_number,
            'etd' => $file->etd?->toDateString(),
            'eta' => $file->eta?->toDateString(),
            'note' => $file->note,
            'can_landed_cost' => $user->hasPermission('trade.landed_cost'),
            'landed_cost_applied_at' => $file->landed_cost_applied_at?->toDateTimeString(),
            'papers' => $papers,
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
