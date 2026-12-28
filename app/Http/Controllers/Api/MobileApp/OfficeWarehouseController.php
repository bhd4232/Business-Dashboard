<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Filament\Resources\Purchases\Schemas\PurchaseWizard;
use App\Http\Controllers\Controller;
use App\Ims\Warehouse\ImportJourneyActions;
use App\Ims\Warehouse\ImportPermissions;
use App\Ims\Warehouse\LcFileActions;
use App\Ims\Warehouse\SellingFigures;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Models\Category;
use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\Container;
use App\Models\LcFile;
use App\Models\Product;
use App\Ims\Warehouse\ImportAlerts;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Models\PurchaseItem;
use App\Models\ResellerCommission;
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
use App\Services\ReportExportService;
use App\Services\TradePortalCompanies;
use App\Support\BanglaPdf;
use App\Support\CompanyMedia;
use App\Support\MemoryLimit;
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

    // The journey's lists live in ImportJourneyActions (shared with the Manager portal); kept here for older callers.
    public const IN_TRANSIT_STATUSES = ImportJourneyActions::IN_TRANSIT_STATUSES;

    public const AT_PORT_STATUSES = ImportJourneyActions::AT_PORT_STATUSES;

    public const PURCHASE_DOC_TYPES = ImportJourneyActions::PURCHASE_DOC_TYPES;

    public const PAYMENT_ROUTES = ImportJourneyActions::PAYMENT_ROUTES;

    public const STEP_PAPERS = ImportJourneyActions::STEP_PAPERS;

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
        protected ImportJourneyActions $journey,
        protected LcFileActions $lcActions,
        protected SellingFigures $selling,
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
        // Selling door (owner 2026-12-24): the orders, or the sales figures of the reports.
        $canOrders = $user->hasPermission('sales.view');
        $canSelling = $canOrders || self::canSalesFigures($user);

        if (! $canImports && ! $canStock && ! $canLc && ! $canSelling) {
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
        // CEO-031: of the low ones, those at nothing and those still on the shelf.
        $outOfStockCount = 0;
        $runningLowCount = 0;
        $activeShipmentsCount = 0;
        $activeImports = [];
        $companyCards = [];
        $lateCount = 0;
        $portOverdueCount = 0;
        /** @var array<string, float> $moneyInImports currency => total of the open imports */
        $moneyInImports = [];
        /** The Selling door's numbers, for the one chosen company only (never added up). */
        $sellingDoor = null;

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
                &$outOfStockCount,
                &$runningLowCount,
                &$lowStockCount,
                &$activeShipmentsCount,
                &$activeImports,
                &$lateCount,
                &$portOverdueCount,
                &$moneyInImports,
                $canSelling,
                $companyFilter,
                &$sellingDoor,
            ): void {
                if ($canSelling && $companyFilter > 0 && $matchesFilter) {
                    $sellingDoor = [
                        'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                        ...collect($this->selling->door())->map(fn ($v) => is_float($v) ? $this->decimal($v) : $v)->all(),
                    ];
                }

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
                            if ($qty <= 0) {
                                $outOfStockCount++;
                            } else {
                                $runningLowCount++;
                            }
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
                'logo_url' => OfficeWebsiteController::logoUrl($company),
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
            'out_of_stock_count' => $outOfStockCount,
            'running_low_count' => $runningLowCount,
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
            'can_selling' => $canSelling,
            'can_orders' => $canOrders,
            'selling' => $sellingDoor,
            'companies' => $companyCards,
            'active_imports' => array_slice($activeImports, 0, 5),
        ]);
    }

    // ------------------------------------------------------------------ W7 Selling (owner 2026-12-24)

    /**
     * Warehouse → Selling: one company's sales for today, the last 7 days, this month or
     * calendar days (docs/mobile-app/SELLING-PLAN.md): totals with profit, collected and the
     * change on the days before; where they came from; day by day; the products sold most with
     * their profit; cancelled and returned; top customers and what customers owe; each
     * reseller; and the orders in hand. Figures from SellingFigures only.
     */
    public function selling(Request $request): JsonResponse
    {
        $scope = $this->sellingScope($request);
        if ($scope instanceof JsonResponse) {
            return $scope;
        }
        [$user, $company, $period, $from, $to, $canOrders] = $scope;
        // Profit, margin and "sold at a loss" are cost figures: only for someone who may see cost
        // prices, as on the web Reports (User::canSeeCostPrice(), inventory.view_cost_price).
        $canCost = $user->canSeeCostPrice();

        $payload = $this->context->within($company, function () use ($user, $company, $period, $from, $to, $canOrders, $canCost): array {
            $totals = $this->selling->totals($from, $to);
            $profit = $this->selling->profit($from, $to, $totals['sales']);
            $previous = $this->selling->previous($period, $from, $to, $totals['sales']);
            $lost = $this->selling->lost($from, $to);
            $dues = $this->selling->dues(0);
            $canResellers = self::canResellers($user);
            $attention = $this->selling->attention($from, $to);

            return [
                'totals' => [
                    ...collect($totals)->map(fn ($v, string $k) => $k === 'orders' ? $v : $this->decimal($v))->all(),
                    'profit' => $canCost ? $this->decimal($profit['profit']) : null,
                    'margin_percent' => $canCost ? $profit['margin_percent'] : null,
                    'collected' => $this->decimal($this->selling->collected($from, $to)),
                ],
                'previous' => [...$previous, 'sales' => $this->decimal($previous['sales'])],
                'cancelled' => ['orders' => $lost['cancelled']['orders'], 'amount' => $this->decimal($lost['cancelled']['amount'])],
                'returned' => ['orders' => $lost['returned']['orders'], 'amount' => $this->decimal($lost['returned']['amount'])],
                'customer_due' => ['total' => $this->decimal($dues['total']), 'count' => $dues['count']],
                'sources' => array_map(fn (array $line): array => [
                    ...$line,
                    'sales' => $this->decimal($line['sales']),
                ], $this->selling->sources($from, $to)),
                'trend' => $this->sellingTrend($this->selling->trend($from, $to)),
                'products' => array_map(fn (array $p): array => $this->sellingProductRow($p, $company, $canCost), $this->selling->products($from, $to)),
                // Sold at a loss, and selling while stock is low: shortcuts for the boss.
                'attention' => [
                    'loss' => $canCost ? array_map(fn (array $p): array => $this->attentionRow($p, $company, $canCost), $attention['loss']) : [],
                    'low_stock' => array_map(fn (array $p): array => $this->attentionRow($p, $company, $canCost), $attention['low_stock']),
                ],
                'customers' => array_map(fn (array $c): array => [
                    ...$c,
                    'sales' => $this->decimal($c['sales']),
                    'due' => $this->decimal($c['due']),
                ], $this->selling->customers($from, $to)),
                // Each reseller only for someone who may see the reseller report, where resellers are on.
                'resellers' => $canResellers ? array_map(fn (array $r): array => [
                    ...$r,
                    'sales' => $this->decimal($r['sales']),
                    'profit' => $this->decimal($r['profit']),
                    'payable' => $this->decimal($r['payable']),
                ], $this->selling->resellers($from, $to)) : null,
                // The orders in hand are only for someone who may open the orders.
                'stages' => $canOrders ? $this->selling->stages() : null,
                'can_resellers' => $canResellers,
            ];
        });

        $canResellers = $payload['can_resellers'];
        unset($payload['can_resellers']);

        return response()->json([
            'ok' => true,
            ...$this->sellingHead($company, $period, $from, $to),
            ...$payload,
            'can' => [
                'orders' => $canOrders,
                'customers' => $canOrders,
                'create_order' => $user->hasPermission('sales.create'),
                'export' => $user->canExportReports(),
                'resellers' => $canResellers,
                'cost_price' => $canCost,
            ],
        ]);
    }

    /**
     * Warehouse → Selling → products: every product sold in the days picked, most pieces first,
     * with money and profit; `q` finds a product by name or SKU, also one that did not sell.
     */
    public function sellingProducts(Request $request): JsonResponse
    {
        $scope = $this->sellingScope($request);
        if ($scope instanceof JsonResponse) {
            return $scope;
        }
        [$user, $company, $period, $from, $to] = $scope;
        $canCost = $user->canSeeCostPrice();
        $search = trim((string) $request->query('q', ''));
        // "Most profit" sorts by a cost figure: only for someone who may see cost prices.
        $sorts = $canCost ? ['quantity', 'revenue', 'profit'] : ['quantity', 'revenue'];
        $sort = in_array($request->query('sort'), $sorts, true) ? (string) $request->query('sort') : 'quantity';

        $items = $this->context->within($company, fn (): array => array_map(
            fn (array $p): array => $this->sellingProductRow($p, $company, $canCost),
            $this->selling->products($from, $to, $search !== '' ? 50 : 200, $search, $sort),
        ));

        return response()->json([
            'ok' => true,
            ...$this->sellingHead($company, $period, $from, $to),
            'sort' => $sort,
            'items' => $items,
            'can' => ['cost_price' => $canCost],
        ]);
    }

    /** Warehouse → Selling → one product: pieces, money, profit, prices, where from, day by day, latest orders. */
    public function sellingProduct(Request $request, int $product): JsonResponse
    {
        $scope = $this->sellingScope($request);
        if ($scope instanceof JsonResponse) {
            return $scope;
        }
        [$user, $company, $period, $from, $to, $canOrders] = $scope;
        $canCost = $user->canSeeCostPrice();

        $payload = $this->context->within($company, function () use ($product, $company, $period, $from, $to, $canCost): ?array {
            $model = Product::query()->withTrashed()->find($product);
            if (! $model instanceof Product) {
                return null;
            }
            $figures = $this->selling->product($model, $from, $to);
            $previous = $this->selling->productPrevious($model, $period, $from, $to, $figures['quantity']);
            $money = fn (?float $v): ?string => $v === null ? null : $this->decimal($v);

            return [
                'product' => [
                    'product_id' => (int) $model->getKey(),
                    'name' => (string) $model->name,
                    'sku' => $model->sku,
                    'image_url' => $this->productPicture($model->image, $company),
                    'stock' => $figures['stock'],
                    'reorder_level' => $figures['reorder_level'],
                    'low_stock' => $figures['low_stock'],
                    'last_sold' => $figures['last_sold'],
                ],
                'previous' => [...$previous, 'revenue' => $money($previous['revenue'])],
                'totals' => [
                    'quantity' => $figures['quantity'],
                    'orders' => $figures['orders'],
                    'revenue' => $money($figures['revenue']),
                    'cost' => $canCost ? $money($figures['cost']) : null,
                    'profit' => $canCost ? $money($figures['profit']) : null,
                    'average_price' => $money($figures['average_price']),
                    'lowest_price' => $money($figures['lowest_price']),
                    'highest_price' => $money($figures['highest_price']),
                ],
                'sources' => array_map(fn (array $s): array => [...$s, 'revenue' => $money($s['revenue'])], $figures['sources']),
                'trend' => $this->sellingTrend($figures['trend']),
                'recent' => array_map(fn (array $r): array => [
                    ...$r,
                    'company_id' => (int) $company->getKey(),
                    'unit_price' => $money($r['unit_price']),
                    'total' => $money($r['total']),
                ], $figures['recent']),
            ];
        });

        if ($payload === null) {
            return $this->notFound();
        }

        return response()->json([
            'ok' => true,
            ...$this->sellingHead($company, $period, $from, $to),
            ...$payload,
            'can' => ['orders' => $canOrders, 'cost_price' => $canCost],
        ]);
    }

    /** Warehouse → Selling → what customers owe now (the ERP's Customer dues report), biggest first. */
    public function sellingDues(Request $request): JsonResponse
    {
        $scope = $this->sellingScope($request);
        if ($scope instanceof JsonResponse) {
            return $scope;
        }
        [$user, $company, $period, $from, $to, $canOrders] = $scope;

        $dues = $this->context->within($company, fn (): array => $this->selling->dues(200));

        return response()->json([
            'ok' => true,
            ...$this->sellingHead($company, $period, $from, $to),
            'total' => $this->decimal($dues['total']),
            'count' => $dues['count'],
            'items' => array_map(fn (array $c): array => [
                ...$c,
                'company_id' => (int) $company->getKey(),
                'due' => $this->decimal($c['due']),
            ], $dues['customers']),
            'can' => ['customers' => $canOrders, 'export' => $user->canExportReports()],
        ]);
    }

    /**
     * Warehouse → Selling → the ERP's own report file for the days picked: the sales, profit or
     * customer dues report, as PDF or Excel. Same files and audit as the web Reports page.
     */
    public function sellingReport(Request $request, string $type, ReportExportService $exports, CompanySettingsService $settings): Response|JsonResponse
    {
        $scope = $this->sellingScope($request);
        if ($scope instanceof JsonResponse) {
            return $scope;
        }
        [$user, $company, , $from, $to] = $scope;

        // The Profit report is all cost figures (ProfitReport::canAccess()): cost-price people only.
        if (! $user->canExportReports() || ($type === 'profit' && ! $user->canSeeCostPrice())) {
            return $this->forbidden();
        }

        if (! in_array($type, self::SELLING_REPORTS, true)) {
            return $this->notFound();
        }

        $format = $request->query('format') === 'xlsx' ? 'xlsx' : 'pdf';
        $request->query->set('date_from', $from->toDateString());
        $request->query->set('date_to', $to->toDateString());

        // Built whole inside the company: a streamed file would read its rows after the company is let go.
        [$bytes, $filename, $mime] = $this->context->within($company, function () use ($exports, $settings, $request, $type, $format, $from, $to): array {
            $exports->audit($request, $format, $type);

            if ($format === 'xlsx') {
                $streamed = $exports->downloadXlsx($type, $from->toDateString(), $to->toDateString());
                ob_start();
                $streamed->sendContent();
                $bytes = (string) ob_get_clean();
                $disposition = (string) $streamed->headers->get('Content-Disposition');
                $filename = trim(Str::after($disposition, 'filename='), '"') ?: $type.'.xlsx';

                return [$bytes, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
            }

            // The same PDF as the web Reports page (mPDF with Bangla and the ৳ sign), not the old dompdf one.
            MemoryLimit::atLeast();
            $data = $exports->pdfData($type, $from->toDateString(), $to->toDateString());
            $html = view('reports.pdf', [...$data, 'company' => $settings->profile()])->render();

            return [
                BanglaPdf::render($html, $data['title'], 'A4-L', ['use_kwt' => true]),
                $data['filename'],
                'application/pdf',
            ];
        });

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** The reports Warehouse → Selling offers as files. */
    public const SELLING_REPORTS = ['sales', 'profit', 'customer-dues'];

    /**
     * Who may open Warehouse → Selling, for which company and days.
     *
     * @return array{0: User, 1: Company, 2: string, 3: \Carbon\Carbon, 4: \Carbon\Carbon, 5: bool}|JsonResponse
     */
    protected function sellingScope(Request $request): array|JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $canOrders = $user->hasPermission('sales.view');

        if (! $canOrders && ! self::canSalesFigures($user)) {
            return $this->forbidden();
        }

        $companyId = (int) $request->query('company_id', 0);
        $company = $this->staffAccess->companiesFor($user)->first(fn (Company $c): bool => (int) $c->getKey() === $companyId);

        if (! $company instanceof Company) {
            return $this->notFound();
        }

        [$period, $from, $to] = SellingFigures::range(
            (string) $request->query('period', 'today'),
            $request->query('from'),
            $request->query('to'),
        );

        return [$user, $company, $period, $from, $to, $canOrders];
    }

    /** @return array<string, mixed> */
    protected function sellingHead(Company $company, string $period, \Carbon\Carbon $from, \Carbon\Carbon $to): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    /**
     * @param  array{unit: string, points: list<array<string, mixed>>}  $trend
     * @return array{unit: string, points: list<array<string, mixed>>}
     */
    protected function sellingTrend(array $trend): array
    {
        return [
            'unit' => $trend['unit'],
            'points' => array_map(fn (array $p): array => [...$p, 'sales' => $this->decimal($p['sales'])], $trend['points']),
        ];
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    protected function sellingProductRow(array $p, Company $company, bool $canCost = true): array
    {
        return [
            'product_id' => $p['product_id'],
            'name' => $p['name'],
            'sku' => $p['sku'] ?? null,
            'image_url' => $this->productPicture($p['image'], $company),
            'quantity' => $p['quantity'],
            'orders' => $p['orders'] ?? 0,
            'revenue' => $this->decimal($p['revenue']),
            'profit' => $canCost ? $this->decimal($p['profit'] ?? 0) : null,
            'sold' => $p['sold'] ?? true,
        ];
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    protected function attentionRow(array $p, Company $company, bool $canCost = true): array
    {
        return [
            'product_id' => $p['product_id'],
            'name' => $p['name'],
            'sku' => $p['sku'] ?? null,
            'image_url' => $this->productPicture($p['image'], $company),
            'quantity' => $p['quantity'],
            'revenue' => $this->decimal($p['revenue']),
            'profit' => $canCost ? $this->decimal($p['profit']) : null,
            'stock' => $p['stock'],
            'reorder_level' => $p['reorder_level'],
        ];
    }

    /** May this person see each reseller's selling (the web Reseller sales report's rule)? Call inside the company. */
    public static function canResellers(User $user): bool
    {
        return $user->canPerformModelAbility('viewAny', ResellerCommission::class)
            && ResellerResource::resellerModuleEnabledForCurrentContext();
    }

    /** May this person see sales figures without the orders (the app Reports' rule)? */
    public static function canSalesFigures(User $user): bool
    {
        return $user->hasPermission('reports.view') || $user->hasPermission('finance.dashboard');
    }

    protected function productPicture(?string $path, Company $company): ?string
    {
        if (blank($path)) {
            return null;
        }

        try {
            return CompanyMedia::filamentPublicUrl($path, $company) ?: null;
        } catch (\Throwable) {
            return null;
        }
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
                'logo_url' => OfficeWebsiteController::logoUrl($company),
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
                    'pi_number' => ['nullable', 'string', 'max:255'],
                    'pi_date' => ['nullable', 'date'],
                    'freight_usd' => ['nullable', 'numeric', 'min:0'],
                    'note' => ['nullable', 'string', 'max:2000'],
                    'items' => ['required', 'array', 'min:1', 'max:50'],
                    'items.*.hs_code' => ['nullable', 'string', 'max:50'],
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
                    'hs_code' => filled($row['hs_code'] ?? null) ? trim((string) $row['hs_code']) : ($product->hs_code ?: null),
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
                    'pi_number' => filled($data['pi_number'] ?? null) ? trim((string) $data['pi_number']) : null,
                    'pi_date' => filled($data['pi_number'] ?? null) ? ($data['pi_date'] ?? $data['purchase_date']) : null,
                    'freight_usd' => isset($data['freight_usd']) && $data['freight_usd'] !== '' ? round((float) $data['freight_usd'], 2) : null,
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
        return $this->inStaffCompany($request, $company, 'purchasing.view', fn (Company $company, User $user): JsonResponse => $this->journey->show($company, $user, $purchase, ImportPermissions::office()));
    }

    public function importAdvance(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company, User $user): JsonResponse => $this->journey->advance($request, $company, $user, $purchase, ImportPermissions::office()));
    }

    /** Correct the day and note of a finished step (ImportJourneyActions::correctStep()). */
    public function importStepDate(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company, User $user): JsonResponse => $this->journey->correctStep($request, $company, $user, $purchase, ImportPermissions::office()));
    }

    public function importLogistics(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company, User $user): JsonResponse => $this->journey->logistics($request, $company, $user, $purchase, ImportPermissions::office()));
    }

    public function importDocument(Request $request, int $company, int $purchase, string $type): Response
    {
        if (! in_array($type, self::PURCHASE_DOC_TYPES, true)) {
            return $this->notFound();
        }

        return $this->inStaffCompany($request, $company, 'purchasing.view', fn (Company $company): Response => $this->journey->document($company, $purchase, $type, (string) $request->query('format', 'pdf')));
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
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company, User $user): JsonResponse => $this->journey->transportMode($request, $company, $user, $purchase, ImportPermissions::office()));
    }

    /** LC or TT, into the purchase's own "Payment Method" field (ImportJourneyActions::paymentTerms()). */
    /** The PI's own details (owner 2026-12-13): PI no. and date, USD price and HS code of each item. */
    public function importPiDetails(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company, User $user): JsonResponse => $this->journey->piDetails($request, $company, $user, $purchase, ImportPermissions::office()));
    }

    /** The bank request letter (LC opening or TT payment) as PDF or Word. */
    public function importBankLetter(Request $request, int $company, int $purchase): Response
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company): Response => $this->journey->bankLetter($request, $purchase));
    }

    public function importPaymentTerms(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company, User $user): JsonResponse => $this->journey->paymentTerms($request, $company, $user, $purchase, ImportPermissions::office()));
    }

    /** Upload a journey paper (LC copy, TT copy, factory documents, other) from the camera or a file. */
    public function importAttachmentUpload(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inStaffCompany($request, $company, 'purchasing.update', fn (Company $company, User $user): JsonResponse => $this->journey->uploadPaper($request, $company, $user, $purchase, ImportPermissions::office()));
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

            try {
                $this->storeJourneyPaper(
                    $company, $user, $record, (string) ($data['kind'] ?? PurchaseAttachment::KIND_FACTORY_DOCUMENTS),
                    Str::limit((string) $file->filename, 240, ''), (string) ($file->mime ?: 'application/octet-stream'),
                    $ext, $bytes, null, (int) $file->getKey(),
                );
            } catch (ValidationException $exception) {
                return $this->refused(collect($exception->errors())->flatten()->first() ?? __('The paper could not be saved.'));
            }

            return response()->json([
                'ok' => true,
                'message' => __('Saved to :number.', ['number' => $record->purchase_number]),
                ...$this->importDetailPayload($company, $user, $record->fresh()->load($this->importDetailRelations())),
            ], 201);
        });
    }

    public function importAttachmentDownload(Request $request, int $company, int $purchase, int $attachment): Response
    {
        return $this->inStaffCompany($request, $company, 'purchasing.view', fn (Company $company): Response => $this->journey->downloadPaper($company, $purchase, $attachment));
    }

    /** Stores one journey paper (ImportPapers); an LC copy moves the LC file to "LC opened". */
    protected function storeJourneyPaper(Company $company, User $user, Purchase $purchase, string $kind, string $filename, string $mime, string $ext, string $bytes, ?string $label = null, ?int $emailAttachmentId = null): PurchaseAttachment
    {
        return $this->journey->storeJourneyPaper($company, $user, $purchase, $kind, $filename, $mime, $ext, $bytes, $label, $emailAttachmentId);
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
                'logo_url' => OfficeWebsiteController::logoUrl($company),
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
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->lcActions->show($company, $user, $lcFile));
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
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->lcActions->uploadScan($request, $company, $user, $lcFile));
    }

    public function lcAttachmentDownload(Request $request, int $company, int $lcFile, int $attachment): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company): Response => $this->lcActions->downloadScan($company, $lcFile, $attachment));
    }

    public function lcNextStage(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->lcActions->nextStage($company, $user, $lcFile));
    }

    public function lcPaper(Request $request, int $company, int $lcFile, string $document): Response
    {
        if (! array_key_exists($document, LcFile::DOCUMENTS)) {
            return $this->notFound();
        }

        return $this->inTradeCompany($request, $company, 'trade.lc', fn (): Response => $this->lcActions->paper($lcFile, $document));
    }

    // ------------------------------------------------------------------ W5 Landed Cost

    public function landedCostShow(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->lcActions->landedCost($company, $lcFile));
    }

    public function landedCostAddLine(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->lcActions->addCostLine($company, $lcFile, $request->only(['kind', 'label', 'source', 'amount', 'paid_on', 'note'])));
    }

    public function landedCostDeleteLine(Request $request, int $company, int $lcFile, int $line): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->lcActions->removeCostLine($company, $lcFile, $line));
    }

    public function landedCostApply(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->lcActions->apply($company, $lcFile));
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
        return $this->journey->detailRelations();
    }

    /** @return list<string> */
    protected function lcDetailRelations(): array
    {
        return $this->lcActions->detailRelations();
    }

    /** @return array<string, mixed> */
    protected function importRowPayload(Company $company, Purchase $purchase): array
    {
        return $this->journey->rowPayload($company, $purchase);
    }

    /** @return array<string, mixed> */
    protected function importDetailPayload(Company $company, User $user, Purchase $purchase): array
    {
        return $this->journey->detailPayload($company, $user, $purchase, ImportPermissions::office());
    }

    /** @return array<string, mixed> */
    protected function lcRowPayload(Company $company, LcFile $file): array
    {
        return $this->lcActions->rowPayload($company, $file);
    }

    /** @return array<string, mixed> */
    protected function lcDetailPayload(Company $company, User $user, LcFile $file): array
    {
        return $this->lcActions->detailPayload($company, $user, $file);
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
