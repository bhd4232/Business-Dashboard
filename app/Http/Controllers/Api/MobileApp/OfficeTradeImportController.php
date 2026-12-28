<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Api\MobileApp\Concerns\OpensTradeCompany;
use App\Http\Controllers\Controller;
use App\Ims\Warehouse\ImportJourneyActions;
use App\Ims\Warehouse\ImportPermissions;
use App\Ims\Warehouse\LcFileActions;
use App\Models\Company;
use App\Models\LandedCostLine;
use App\Models\LcFile;
use App\Models\MachineSerial;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DeliveryChallanService;
use App\Services\LandedCostService;
use App\Services\LcFileService;
use App\Services\MachineSerialService;
use App\Services\PurchaseWorkflowService;
use App\Services\TradeGoodsInService;
use App\Support\ImsNumbers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manager portal phase M3 (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3): Imports (the web
 * Trade "Goods in" + the import journey), LC files with their five papers and scans,
 * Landed cost with the bank rate, and Serial numbers, in the app.
 *
 * Each endpoint checks the web page's "trade.*" permission and a Trade Portal company
 * (OpensTradeCompany). The journey and the LC file go through the same classes as the
 * CEO Warehouse (ImportJourneyActions, LcFileActions); the short purchase through
 * TradeGoodsInService as the web page; moving a step or receiving through
 * PurchaseWorkflowService, so the LC stage, shipment and container move along.
 */
class OfficeTradeImportController extends Controller
{
    use OpensTradeCompany;

    private const PER_PAGE = 30;

    /** The list's filters: everything not cancelled (the web list), or one part of the journey. */
    public const IMPORT_FILTERS = ['all', 'waiting', 'on_the_way', 'at_port', 'arrived'];

    /** The web LC form's fields the app sends back (LcFileService::formRules()), with goods_used a yes / no. */
    private const LC_DATE_FIELDS = ['pi_date', 'lc_date', 'opening_letter_date', 'cover_note_date', 'psi_date', 'etd', 'eta', 'bl_date', 'ci_date', 'certificate_date', 'shipment_advice_date', 'drl_date'];

    public function __construct(
        private readonly ImportJourneyActions $journey,
        private readonly LcFileActions $lcActions,
        private readonly TradeGoodsInService $goodsIn,
        private readonly PurchaseWorkflowService $workflow,
        private readonly LcFileService $lcFiles,
        private readonly LandedCostService $landedCost,
        private readonly MachineSerialService $serials,
        private readonly DeliveryChallanService $challans,
    ) {}

    // ------------------------------------------------------------------ Imports (Goods in + journey)

    /**
     * GET office/trade/imports?company=&filter=all|waiting|on_the_way|at_port|arrived&q=&page=:
     * the web Goods in list (not cancelled, newest first, supplier / LC no. search) with
     * each purchase's place on its journey.
     */
    public function imports(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.purchases', function (Company $company) use ($request): JsonResponse {
            $q = trim((string) $request->query('q', ''));
            $filter = in_array($request->query('filter'), self::IMPORT_FILTERS, true) ? (string) $request->query('filter') : 'all';
            $open = fn (): Builder => Purchase::query()->where('status', '!=', Purchase::STATUS_CANCELLED);

            $page = $open()
                ->with(['supplier:id,name', 'items.product:id,name', 'lcFile', ...\App\Ims\Warehouse\ImportAlerts::RELATIONS])
                ->withCount('items')
                ->when($filter === 'waiting', fn (Builder $query) => $query->where('status', Purchase::STATUS_DRAFT))
                ->when($filter === 'on_the_way', fn (Builder $query) => $query->whereIn('status', ImportJourneyActions::IN_TRANSIT_STATUSES))
                ->when($filter === 'at_port', fn (Builder $query) => $query->whereIn('status', ImportJourneyActions::AT_PORT_STATUSES))
                ->when($filter === 'arrived', fn (Builder $query) => $query->where('status', Purchase::STATUS_RECEIVED))
                ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->where('lc_number', 'like', '%'.$q.'%')
                    ->orWhere('purchase_number', 'like', '%'.$q.'%')
                    ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', '%'.$q.'%'))))
                ->orderByDesc('purchase_date')
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE, ['*'], 'page', max((int) $request->query('page', 1), 1));

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                'counts' => [
                    'waiting' => $open()->where('status', Purchase::STATUS_DRAFT)->count(),
                    'on_the_way' => $open()->whereIn('status', ImportJourneyActions::IN_TRANSIT_STATUSES)->count(),
                    'at_port' => $open()->whereIn('status', ImportJourneyActions::AT_PORT_STATUSES)->count(),
                    'arrived' => $open()->where('status', Purchase::STATUS_RECEIVED)->count(),
                ],
                'rows' => $page->getCollection()->map(fn (Purchase $purchase): array => [
                    ...$this->journey->rowPayload($company, $purchase),
                    'goods' => $this->goodsIn->goodsText($purchase),
                    'date_text' => ImsNumbers::date($purchase->purchase_date),
                ])->values(),
                'page' => $page->currentPage(),
                'has_more' => $page->hasMorePages(),
            ]);
        });
    }

    /** GET office/trade/imports/new?company=: the Goods in form's lists (GoodsInResource::form()). */
    public function importForm(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.purchases', function (Company $company): JsonResponse {
            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                'purchase_date' => now()->toDateString(),
                'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Supplier $supplier): array => ['id' => (int) $supplier->getKey(), 'name' => (string) $supplier->name])->values(),
                'products' => $this->productOptions(),
            ]);
        });
    }

    /** POST office/trade/imports/{company}/suppliers: the form's "+ supplier" (name only, as the web). */
    public function supplierStore(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (): JsonResponse => $this->attempt(function () use ($request): JsonResponse {
            $data = $this->checked($request, ['name' => ['required', 'string', 'max:255']]);
            $supplier = $this->goodsIn->addSupplier((string) $data['name']);

            return response()->json(['ok' => true, 'message' => __('Supplier added.'), 'supplier' => ['id' => (int) $supplier->getKey(), 'name' => (string) $supplier->name]], 201);
        }));
    }

    /**
     * POST office/trade/imports/{company}: the short new purchase (CreateGoodsIn) through
     * TradeGoodsInService; "already in the shop" walks it to Received through the journey.
     */
    public function importStore(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->attempt(function () use ($request, $company, $user): JsonResponse {
            $data = $this->checked($request, [
                'supplier_id' => ['required', 'integer'],
                'purchase_date' => ['required', 'date', 'before_or_equal:today'],
                'lc_number' => ['nullable', 'string', 'max:255'],
                'arrived' => ['nullable', 'boolean'],
                'note' => ['nullable', 'string', 'max:5000'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.product_id' => ['required', 'integer', Rule::in($this->challans->stockProducts()->pluck('id')->all())],
                'items.*.quantity' => ['required', 'integer', 'min:1'],
                'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            ]);

            // The company's own suppliers only (the web form's list).
            if (! Supplier::query()->whereKey((int) $data['supplier_id'])->exists()) {
                throw ValidationException::withMessages(['supplier_id' => __('Please select a valid supplier for this company.')]);
            }

            $purchase = $this->goodsIn->createThroughJourney($data);

            return response()->json([
                'ok' => true,
                'message' => __('Purchase created.'),
                ...$this->importDetail($company, $user, $purchase),
            ], 201);
        }));
    }

    /** GET office/trade/imports/{company}/{purchase}: the journey of one purchase. */
    public function import(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => response()->json([
            'ok' => true,
            ...$this->importDetail($company, $user, Purchase::query()->findOrFail($purchase)),
        ]));
    }

    /** POST office/trade/imports/{company}/{purchase}/advance {status, note}: the next step (or cancel). */
    public function importAdvance(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->withGoodsIn(
            $this->journey->advance($request, $company, $user, $purchase, ImportPermissions::trade()), $company, $user, $purchase,
        ));
    }

    /**
     * POST office/trade/imports/{company}/{purchase}/arrived: "Goods arrived" — through every
     * step left (PurchaseWorkflowService::receiveNow()), never the status by hand.
     */
    public function importArrived(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->attempt(function () use ($company, $user, $purchase): JsonResponse {
            $record = Purchase::query()->findOrFail($purchase);
            $this->workflow->receiveNow($record, __('Goods arrived'));

            return response()->json(['ok' => true, 'message' => __('Goods added to stock'), ...$this->importDetail($company, $user, $record)]);
        }));
    }

    public function importLogistics(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->withGoodsIn(
            $this->journey->logistics($request, $company, $user, $purchase, ImportPermissions::trade()), $company, $user, $purchase,
        ));
    }

    /** Correct the day and note of a finished step (ImportJourneyActions::correctStep()). */
    public function importStepDate(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->withGoodsIn(
            $this->journey->correctStep($request, $company, $user, $purchase, ImportPermissions::trade()), $company, $user, $purchase,
        ));
    }

    public function importTransportMode(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->withGoodsIn(
            $this->journey->transportMode($request, $company, $user, $purchase, ImportPermissions::trade()), $company, $user, $purchase,
        ));
    }

    public function importPaymentTerms(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->withGoodsIn(
            $this->journey->paymentTerms($request, $company, $user, $purchase, ImportPermissions::trade()), $company, $user, $purchase,
        ));
    }

    /** POST office/trade/imports/{company}/{purchase}/attachments (multipart file, kind, label): a journey paper. */
    public function importPaperUpload(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->withGoodsIn(
            $this->journey->uploadPaper($request, $company, $user, $purchase, ImportPermissions::trade()), $company, $user, $purchase,
        ));
    }

    public function importPaper(Request $request, int $company, int $purchase, int $attachment): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company): Response => $this->journey->downloadPaper($company, $purchase, $attachment));
    }

    /** GET office/trade/imports/{company}/{purchase}/documents/{pi|ci|pl}?format=docx: the ERP's PI / CI / PL (PI also as Word). */
    public function importDocument(Request $request, int $company, int $purchase, string $type): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company): Response => $this->journey->document($company, $purchase, $type, (string) $request->query('format', 'pdf')));
    }

    /** POST office/trade/imports/{company}/{purchase}/pi-details: PI number/date, freight, each item's USD price and HS code. */
    public function importPiDetails(Request $request, int $company, int $purchase): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (Company $company, User $user): JsonResponse => $this->withGoodsIn(
            $this->journey->piDetails($request, $company, $user, $purchase, ImportPermissions::trade()), $company, $user, $purchase,
        ));
    }

    /** POST office/trade/imports/{company}/{purchase}/bank-letter: the bank request letter (LC or TT), PDF or Word. */
    public function importBankLetter(Request $request, int $company, int $purchase): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.purchases', fn (): Response => $this->journey->bankLetter($request, $purchase));
    }

    // ------------------------------------------------------------------ LC files

    /** GET office/trade/lc-files?company=&stage=&q=&page=: the web LC file list (LcFileResource::table()). */
    public function lcFiles(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.lc', function (Company $company) use ($request): JsonResponse {
            $q = trim((string) $request->query('q', ''));
            $stage = (string) $request->query('stage', '');

            $page = LcFile::query()
                ->with(['purchase.supplier:id,name', 'purchase.items'])
                ->when(array_key_exists($stage, LcFile::STAGES), fn (Builder $query) => $query->where('stage', $stage))
                ->when($q !== '', fn (Builder $query) => $query->whereHas('purchase', fn (Builder $purchase) => $purchase
                    ->where('lc_number', 'like', '%'.$q.'%')
                    ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', '%'.$q.'%'))))
                ->orderByDesc('id')
                ->paginate(self::PER_PAGE, ['*'], 'page', max((int) $request->query('page', 1), 1));

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                'counts' => [
                    'open' => LcFile::query()->where('stage', '!=', 'cleared')->count(),
                    'cleared' => LcFile::query()->where('stage', 'cleared')->count(),
                    'discrepancy' => LcFile::query()->where('doc_status', 'discrepancy_pending')->count(),
                ],
                'stages' => $this->journey->choiceList(LcFile::STAGES),
                'rows' => $page->getCollection()->map(fn (LcFile $file): array => $this->lcActions->rowPayload($company, $file))->values(),
                'page' => $page->currentPage(),
                'has_more' => $page->hasMorePages(),
            ]);
        });
    }

    /**
     * GET office/trade/lc-files/new?company=: the new LC file form's lists — the purchases
     * without an LC file (labelled as the web: supplier · date · number) with their
     * supplier's saved details, the Business profile's bank accounts, the stages.
     */
    public function lcForm(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.lc', function (Company $company): JsonResponse {
            $purchases = Purchase::query()->with('supplier')->whereDoesntHave('lcFile')->where('status', '!=', Purchase::STATUS_CANCELLED)->latest('id')->get()
                ->map(fn (Purchase $purchase): array => [
                    'id' => (int) $purchase->getKey(),
                    'label' => trim(($purchase->supplier?->name ?? '—').' · '.ImsNumbers::date($purchase->purchase_date).' · '.$purchase->purchase_number),
                    'supplier' => collect(LcFileService::SUPPLIER_FIELDS)->map(fn (string $column): ?string => $this->text($purchase->supplier?->{$column}))->all(),
                ])->values();

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                ...$this->lcChoices($company),
                'purchases' => $purchases,
                'form' => [
                    ...array_fill_keys(array_keys(LcFileService::formRules(false)), null),
                    'goods_used' => false,
                    'stage' => array_key_first(LcFile::STAGES),
                    'doc_status' => array_key_first(LcFile::DOC_STATUSES),
                ],
            ]);
        });
    }

    /** POST office/trade/lc-files/{company}: a new LC file (CreateLcFile, LcFileService::save()). */
    public function lcStore(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->attempt(function () use ($request, $company, $user): JsonResponse {
            $data = $this->checked($request, LcFileService::formRules(true));

            $purchase = Purchase::query()->find((int) $data['purchase_id']);
            if (! $purchase || $purchase->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['purchase_id' => __('Choose the purchase (PI) this LC is for.')]);
            }

            $file = $this->lcFiles->save(null, $data);

            return response()->json(['ok' => true, 'message' => __('LC file created.'), ...$this->lcDetail($company, $user, $file)], 201);
        }));
    }

    /** GET office/trade/lc-files/{company}/{lcFile}: the web's ViewLcFile, with the edit form's values. */
    public function lcFile(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => response()->json([
            'ok' => true,
            ...$this->lcDetail($company, $user, LcFile::query()->findOrFail($lcFile)),
        ]));
    }

    /** POST office/trade/lc-files/{company}/{lcFile}/update: "Edit details" (EditLcFile, every web field). */
    public function lcUpdate(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->attempt(function () use ($request, $company, $user, $lcFile): JsonResponse {
            $record = LcFile::query()->with('purchase.supplier')->findOrFail($lcFile);
            $saved = $this->lcFiles->save($record, $this->checked($request, LcFileService::formRules(false)));

            return response()->json(['ok' => true, 'message' => __('LC file updated.'), ...$this->lcDetail($company, $user, $saved)]);
        }));
    }

    public function lcNextStage(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->withLcExtras(
            $this->lcActions->nextStage($company, $user, $lcFile), $company, $user, $lcFile,
        ));
    }

    /** POST office/trade/lc-files/{company}/{lcFile}/scans (multipart file, label): "Upload scan". */
    public function lcScanUpload(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->withLcExtras(
            $this->lcActions->uploadScan($request, $company, $user, $lcFile), $company, $user, $lcFile,
        ));
    }

    public function lcScan(Request $request, int $company, int $lcFile, int $attachment): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company): Response => $this->lcActions->downloadScan($company, $lcFile, $attachment));
    }

    /** A journey paper of the LC file's purchase (the web page lists them too; PurchasePaperController lets trade.lc open them). */
    public function lcPurchasePaper(Request $request, int $company, int $lcFile, int $attachment): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', function (Company $company) use ($lcFile, $attachment): Response {
            $file = LcFile::query()->with('purchase')->findOrFail($lcFile);

            return $this->journey->paperResponse($company, $file->purchase, $attachment);
        });
    }

    /** GET office/trade/lc-files/{company}/{lcFile}/papers/{document}: one of the five papers as a PDF. */
    public function lcPaper(Request $request, int $company, int $lcFile, string $document): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (): Response => $this->lcActions->paper($lcFile, $document));
    }

    /** POST office/trade/lc-files/{company}/{lcFile}/serials {product_id, serials}: "Serial numbers" (ViewLcFile). */
    public function lcSerials(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.lc', fn (Company $company, User $user): JsonResponse => $this->attempt(function () use ($request, $company, $user, $lcFile): JsonResponse {
            $data = $this->checked($request, ['product_id' => ['required', 'integer'], 'serials' => ['required', 'string', 'max:20000']]);
            $file = LcFile::query()->with('purchase')->findOrFail($lcFile);
            $added = $this->serials->addToPurchase($file->purchase, (int) $data['product_id'], (string) $data['serials']);

            return response()->json([
                'ok' => true,
                'added' => $added,
                'message' => __(':count serial numbers saved', ['count' => $added]),
                ...$this->lcDetail($company, $user, $file),
            ]);
        }));
    }

    // ------------------------------------------------------------------ Landed cost

    public function landedCost(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->withApplyText(
            $this->lcActions->landedCost($company, $lcFile), $lcFile,
        ));
    }

    /** POST …/landed-cost/lines: "Add a cost", with the web window's checks (LandedCost::addLine). */
    public function landedCostAdd(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->attempt(function () use ($request, $company, $lcFile): JsonResponse {
            $data = $this->checked($request, [
                'kind' => ['required', 'string', Rule::in(array_keys(LandedCostLine::KINDS))],
                'label' => ['nullable', 'string', 'max:255', 'required_if:kind,other'],
                'amount' => ['required', 'numeric', 'min:1'],
                'source' => ['required', 'string', Rule::in(array_keys(LandedCostLine::SOURCES))],
                'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
                'note' => ['nullable', 'string', 'max:255'],
            ]);

            return $this->withApplyText($this->lcActions->addCostLine($company, $lcFile, $data), $lcFile);
        }));
    }

    public function landedCostRemove(Request $request, int $company, int $lcFile, int $line): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->withApplyText(
            $this->lcActions->removeCostLine($company, $lcFile, $line), $lcFile,
        ));
    }

    /** POST …/landed-cost/rate {exchange_rate}: "Bank rate" — Taka per US Dollar; empty clears it. */
    public function landedCostRate(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->attempt(function () use ($request, $company, $lcFile): JsonResponse {
            $data = $this->checked($request, ['exchange_rate' => ['nullable', 'numeric', 'min:0.0001']]);
            $rate = filled($data['exchange_rate'] ?? null) ? (float) $data['exchange_rate'] : null;

            return $this->withApplyText($this->lcActions->setRate($company, $lcFile, $rate), $lcFile);
        }));
    }

    public function landedCostApply(Request $request, int $company, int $lcFile): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.landed_cost', fn (Company $company): JsonResponse => $this->withApplyText(
            $this->lcActions->apply($company, $lcFile), $lcFile,
        ));
    }

    // ------------------------------------------------------------------ Serial numbers

    /**
     * GET office/trade/serials?company=&sold=all|yes|no&q=&page=: every machine serial
     * (MachineSerialResource): item, LC no., in the shop or which challan and buyer.
     * Opens with LC files or sales, as the web page.
     */
    public function serialList(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), ['trade.lc', 'trade.sales'], function (Company $company) use ($request): JsonResponse {
            $q = trim((string) $request->query('q', ''));
            $sold = (string) $request->query('sold', 'all');

            $page = MachineSerial::query()
                ->with(['product:id,name', 'purchase:id,lc_number', 'challan:id,challan_number,buyer_name'])
                ->when($sold === 'yes', fn (Builder $query) => $query->whereNotNull('delivery_challan_id'))
                ->when($sold === 'no', fn (Builder $query) => $query->whereNull('delivery_challan_id'))
                ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->where('serial_number', 'like', '%'.$q.'%')
                    ->orWhereHas('product', fn (Builder $product) => $product->where('name', 'like', '%'.$q.'%'))
                    ->orWhereHas('purchase', fn (Builder $purchase) => $purchase->where('lc_number', 'like', '%'.$q.'%'))))
                ->orderBy('serial_number')
                ->paginate(self::PER_PAGE, ['*'], 'page', max((int) $request->query('page', 1), 1));

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company),
                'rows' => $page->getCollection()->map(fn (MachineSerial $serial): array => $this->serialRow($serial))->values(),
                'page' => $page->currentPage(),
                'has_more' => $page->hasMorePages(),
            ]);
        });
    }

    // ------------------------------------------------------------------ Payloads

    /** The shared journey detail, plus what the web Goods in page shows and its "Goods arrived". @return array<string, mixed> */
    protected function importDetail(Company $company, User $user, Purchase $purchase): array
    {
        $fresh = $purchase->fresh()->load($this->journey->detailRelations());
        $detail = $this->journey->detailPayload($company, $user, $fresh, ImportPermissions::trade());
        $goods = $this->goodsIn->goodsText($fresh);

        return [
            ...$detail,
            'goods' => $goods,
            'date_text' => ImsNumbers::date($fresh->purchase_date),
            'can_arrive' => $detail['can_update'] && ! in_array($fresh->status, [Purchase::STATUS_RECEIVED, Purchase::STATUS_CANCELLED], true) && $fresh->items->isNotEmpty(),
            'arrive_text' => __('These go into stock: :items', ['items' => $goods]),
            'paper_kinds' => $this->journey->choiceList(PurchaseAttachment::KINDS),
        ];
    }

    /** A shared journey answer, with the Goods in extras when it succeeded. */
    protected function withGoodsIn(JsonResponse $response, Company $company, User $user, int $purchase): JsonResponse
    {
        if (! $response->isSuccessful()) {
            return $response;
        }

        $data = $response->getData(true);

        return response()->json([...$data, ...$this->importDetail($company, $user, Purchase::query()->findOrFail($purchase))], $response->getStatusCode());
    }

    /**
     * The shared LC detail plus what the web ViewLcFile shows beyond it (supplier as
     * printed, margin in dollars, weights, serials, the purchase's journey papers), the
     * edit form's values and the lists the form picks from.
     *
     * @return array<string, mixed>
     */
    protected function lcDetail(Company $company, User $user, LcFile $file): array
    {
        $file = $file->fresh()->load([...$this->lcActions->detailRelations(), 'purchase.attachments.uploader:id,name']);
        $purchase = $file->purchase;
        $date = fn ($value): ?string => $value ? ImsNumbers::date($value) : null;

        return [
            ...$this->lcActions->detailPayload($company, $user, $file),
            'title' => filled($purchase?->lc_number)
                ? __('LC :number', ['number' => $purchase->lc_number])
                : __('LC file — :supplier', ['supplier' => $purchase?->supplier?->name ?? '—']),
            'facts' => array_values(array_filter([
                ['label' => __('Supplier'), 'value' => (string) ($purchase?->supplier?->company_name ?: $purchase?->supplier?->name)],
                ['label' => __('LC value (USD)'), 'value' => '$ '.\App\Support\BanglaDigits::numberFormat($file->lcValue(), 2)],
                $purchase?->pi_number ? ['label' => __('PI no.'), 'value' => trim($purchase->pi_number.' · '.$date($purchase->pi_date), ' ·')] : null,
                $purchase?->lc_number ? ['label' => __('LC no.'), 'value' => trim($purchase->lc_number.' · '.$date($purchase->lc_date), ' ·')] : null,
                $file->margin_percent !== null ? ['label' => __('Margin %'), 'value' => ImsNumbers::percent($file->margin_percent).' · $ '.\App\Support\BanglaDigits::numberFormat($file->marginUsd(), 2).($file->margin_amount_bdt ? ' · '.ImsNumbers::money($file->margin_amount_bdt) : '')] : null,
                $file->cover_note_number ? ['label' => __('Marine cover note no.'), 'value' => trim($file->cover_note_number.' · '.$date($file->cover_note_date), ' ·')] : null,
                ($file->vessel_name || $file->carrier) ? ['label' => __('Vessel name'), 'value' => collect([$file->carrier, $file->vessel_name])->filter()->implode(' · ')] : null,
                $file->bl_number ? ['label' => __('Bill of lading no.'), 'value' => trim($file->bl_number.' · '.$date($file->bl_date), ' ·')] : null,
                $file->container_number ? ['label' => __('Container no.'), 'value' => trim($file->container_number.' · '.$file->seal_number, ' ·')] : null,
                $file->eta ? ['label' => __('ETA (arrives)'), 'value' => (string) $date($file->eta)] : null,
                ['label' => __('Net and gross weight of this shipment'), 'value' => \App\Support\BanglaDigits::numberFormat($file->netWeight(), 0).' / '.\App\Support\BanglaDigits::numberFormat($file->grossWeight(), 0).' KGS'],
            ])),
            'serials' => MachineSerial::query()->with(['product:id,name', 'purchase:id,lc_number', 'challan:id,challan_number,buyer_name'])
                ->where('purchase_id', $purchase?->getKey())->orderBy('serial_number')->get()
                ->map(fn (MachineSerial $serial): array => $this->serialRow($serial))->values(),
            'serial_items' => $purchase ? $purchase->items->map(fn ($item): array => [
                'product_id' => (int) $item->product_id,
                'label' => ($item->product?->name ?? '—').' × '.(int) $item->quantity,
            ])->values() : [],
            'purchase_papers' => ($purchase?->attachments ?? collect())->sortByDesc('id')->values()->map(fn (PurchaseAttachment $paper): array => [
                'id' => (int) $paper->getKey(),
                'label' => $paper->label,
                'filename' => (string) $paper->filename,
                'kind_label' => PurchaseAttachment::kindLabel($paper->kind),
                'uploaded_by' => $paper->uploader?->name,
                'created_at' => $paper->created_at?->toDateTimeString(),
            ])->all(),
            'form' => $this->lcFormValues($file),
            ...$this->lcChoices($company),
        ];
    }

    /** A shared LC answer, with the Manager extras when it succeeded. */
    protected function withLcExtras(JsonResponse $response, Company $company, User $user, int $lcFile): JsonResponse
    {
        if (! $response->isSuccessful()) {
            return $response;
        }

        return response()->json([...$response->getData(true), ...$this->lcDetail($company, $user, LcFile::query()->findOrFail($lcFile))], $response->getStatusCode());
    }

    /** The edit form's values (LcFileService::formData()), as text the app puts back in its boxes. @return array<string, mixed> */
    protected function lcFormValues(LcFile $file): array
    {
        $data = $this->lcFiles->formData($file);
        $values = [];

        foreach (array_keys(LcFileService::formRules(false)) as $field) {
            $values[$field] = $field === 'goods_used' ? (bool) ($data[$field] ?? false) : $this->text($data[$field] ?? null);
        }

        foreach (self::LC_DATE_FIELDS as $field) {
            $values[$field] = isset($data[$field]) && $data[$field] !== null ? substr((string) $data[$field], 0, 10) : null;
        }

        return $values;
    }

    /** @return array<string, mixed> the LC form's pick lists: stages, documents at the bank, the Business profile's bank accounts */
    protected function lcChoices(Company $company): array
    {
        return [
            'stage_options' => $this->journey->choiceList(LcFile::STAGES),
            'doc_status_options' => $this->journey->choiceList(LcFile::DOC_STATUSES),
            'bank_accounts' => collect($company->bank_accounts ?? [])
                ->filter(fn ($bank): bool => is_array($bank) && filled($bank['bank_name'] ?? null))
                ->values()
                ->map(fn (array $bank): array => [
                    'label' => trim(($bank['bank_name'] ?? '').' '.($bank['branch'] ?? '').' · '.($bank['account_number'] ?? '')),
                    'account_name' => $this->text($bank['account_name'] ?? null),
                    'account_number' => $this->text($bank['account_number'] ?? null),
                ])->all(),
        ];
    }

    /** The landed cost answer with the "Apply" window's text (LandedCost::apply()'s modal). */
    protected function withApplyText(JsonResponse $response, int $lcFile): JsonResponse
    {
        if (! $response->isSuccessful()) {
            return $response;
        }

        $file = LcFile::query()->findOrFail($lcFile);
        $items = collect($this->landedCost->worksheet($file)['items'])
            ->filter(fn (array $item): bool => $item['landed_unit'] > 0)
            ->map(fn (array $item): string => $item['product'].' '.ImsNumbers::money($item['landed_unit']))
            ->implode('; ');

        return response()->json([
            ...$response->getData(true),
            'title' => filled($file->purchase?->lc_number) ? __('LC :number', ['number' => $file->purchase->lc_number]) : (string) $file->purchase?->supplier?->name,
            'apply_text' => __('Each item\'s buying price becomes its own landed cost per unit: :items. The stock value and the profit then use it. You can apply again after adding costs.', ['items' => $items]),
        ], $response->getStatusCode());
    }

    /** @return array<string, mixed> */
    protected function serialRow(MachineSerial $serial): array
    {
        return [
            'id' => (int) $serial->getKey(),
            'serial_number' => (string) $serial->serial_number,
            'product' => (string) ($serial->product?->name ?? ''),
            'lc_number' => $serial->purchase?->lc_number,
            'sold' => $serial->isSold(),
            'where' => $serial->isSold()
                ? __('Challan :number, :buyer', ['number' => $serial->challan?->challan_number, 'buyer' => $serial->challan?->buyer_name])
                : __('In the shop'),
        ];
    }

    /** The items the Goods in form picks from (DeliveryChallanResource::productOptions()). @return list<array<string, mixed>> */
    protected function productOptions(): array
    {
        return $this->challans->stockProducts()->map(fn (Product $product): array => [
            'id' => (int) $product->getKey(),
            'name' => (string) $product->name,
            'unit' => $product->unit,
            'stock' => (int) $product->stock,
            'label' => __(':name (:stock :unit left)', ['name' => $product->name, 'stock' => (int) $product->stock, 'unit' => $product->unit ?: 'pcs']),
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    protected function companyHead(Company $company): array
    {
        /** @var User $user */
        $user = request()->attributes->get('mobile_app_user');

        return [
            ...$this->journey->companyKeys($company),
            'companies' => $this->tradeCompanyList($user),
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function checked(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /**
     * Runs $work; a refusal (the form's checks or the service's own rules) comes back as
     * 422 "refused" with every reason, as the web's TradeErrors notice.
     *
     * @param  callable(): JsonResponse  $work
     */
    protected function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (ValidationException $exception) {
            return response()->json([
                'ok' => false,
                'error' => 'refused',
                'message' => collect($exception->errors())->flatten()->unique()->implode("\n"),
                'errors' => $exception->errors(),
            ], 422);
        }
    }

    protected function text(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
