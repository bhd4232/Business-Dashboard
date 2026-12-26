<?php

namespace App\Ims\Warehouse;

use App\Models\Company;
use App\Models\Container;
use App\Models\LcFile;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Models\PurchaseItem;
use App\Models\PurchaseStatusTransition;
use App\Models\Shipment;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanySettingsService;
use App\Services\CompanyStorageService;
use App\Services\LcFileService;
use App\Services\PurchaseWorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The China-to-BD import journey of one purchase, as the mobile app works it: the detail
 * (steps, papers, LC, shipment), moving a step, the shipment details, sea or air, LC or TT,
 * the journey papers and the PI / CI / PL. Shared by the CEO / staff Warehouse
 * (OfficeWarehouseController, "purchasing.*") and the Manager portal
 * (OfficeTradeImportController, "trade.purchases"), so both sides answer the same
 * (docs/mobile-app/MANAGER-PORTAL-PLAN.md §4). The caller has already checked the
 * permission and opened the company (CompanyContext); the rules are PurchaseWorkflowService's.
 */
class ImportJourneyActions
{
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
        // Bought: the PI, LC or TT, and the bank request letter made from the PI (owner 2026-12-13).
        Purchase::STATUS_CHINA_PURCHASED => ['pi', 'payment', 'bank_letter', 'lc_copy', 'tt_copy'],
        // Leaving the factory: the PI and letter again, and the bank's LC / TT copy is asked for here.
        Purchase::STATUS_FACTORY_PICKUP => ['pi', 'bank_letter', 'lc_copy', 'tt_copy', 'factory_documents'],
        Purchase::STATUS_CHITTAGONG_ARRIVED => ['pl'],
        Purchase::STATUS_DHAKA_AIRPORT_ARRIVED => ['pl'],
    ];

    public function __construct(
        protected PurchaseWorkflowService $purchaseWorkflow,
        protected LcFileService $lcFileService,
        protected CompanySettingsService $settings,
        protected CompanyStorageService $storage,
        protected ImportPapers $papers,
    ) {}

    // ------------------------------------------------------------------ Endpoints

    public function show(Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
        $record = Purchase::query()->with($this->detailRelations())->findOrFail($purchase);

        return response()->json(['ok' => true, ...$this->detailPayload($company, $user, $record, $can)]);
    }

    /** Moves the purchase to the step it asks for (or cancels it), through PurchaseWorkflowService. */
    public function advance(Request $request, Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
        $status = (string) $request->input('status', '');
        $note = $request->input('note');
        $date = $request->input('date');

        if (! array_key_exists($status, Purchase::STATUSES)) {
            return $this->refused(__('Please select a valid purchase status.'));
        }
        if ($note !== null && (! is_string($note) || mb_strlen($note) > 300)) {
            return $this->refused(__('Note may not be greater than 300 characters.'));
        }
        if (filled($date) && (! is_string($date) || Validator::make(['date' => $date], ['date' => 'date_format:Y-m-d'])->fails())) {
            return $this->refused(__('Please choose a valid date.'));
        }

        $record = Purchase::query()->findOrFail($purchase);

        // Owner 2026-12-13: when the goods are loaded at the factory, the bank's LC or TT copy is asked for.
        // Owner 2026-12-26: not every import has one, so the person may choose to move without it.
        $withoutBankCopy = $status !== Purchase::STATUS_CANCELLED && $this->needsBankCopy($record);
        if ($withoutBankCopy && ! $request->boolean('without_bank_copy')) {
            return $this->refused(self::bankCopyMissingMessage());
        }

        try {
            $this->purchaseWorkflow->transition($record, $status, filled($note) ? trim($note) : null, filled($date) ? $date : null);
        } catch (ValidationException $exception) {
            return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Could not update purchase status.'));
        }

        if ($withoutBankCopy) {
            $this->recordBankCopySkipped($record, $status);
        }

        return $this->fresh($company, $user, $record, $can);
    }

    /** Corrects the day and note of a finished step (owner request 2026-12-26), through PurchaseWorkflowService. */
    public function correctStep(Request $request, Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
        $record = Purchase::query()->findOrFail($purchase);
        $refusal = $this->correctStepRefusal($request, $record);

        return $refusal !== null ? $this->refused($refusal) : $this->fresh($company, $user, $record, $can);
    }

    /** Applies the request's `status` (the step), `date` and `note`; the reason when refused. */
    public function correctStepRefusal(Request $request, Purchase $purchase): ?string
    {
        $note = $request->input('note');
        $date = $request->input('date');

        if ($note !== null && (! is_string($note) || mb_strlen($note) > 500)) {
            return __('Note may not be greater than 500 characters.');
        }
        if (! is_string($date) || Validator::make(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->fails()) {
            return __('Please choose a valid date.');
        }

        try {
            $this->purchaseWorkflow->correctStep($purchase, (string) $request->input('status', ''), $date, filled($note) ? trim($note) : null);
        } catch (ValidationException $exception) {
            return collect($exception->errors())->flatten()->first() ?? __('The date could not be saved.');
        }

        return null;
    }

    /** The shipment details: the purchase's ports, the shipment + container, and the linked LC file's. */
    public function logistics(Request $request, Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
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

        $fresh = $record->fresh()->load($this->detailRelations());

        return response()->json([
            'ok' => true,
            'message' => __('Shipment details updated.'),
            ...$this->detailPayload($company, $user, $fresh, $can),
        ]);
    }

    /** The PI / CI / PL as a PDF (the ERP's own views). */
    public function document(Company $company, int $purchase, string $type, string $format = 'pdf'): Response
    {
        if (! in_array($type, self::PURCHASE_DOC_TYPES, true)) {
            return $this->notFound();
        }

        $record = Purchase::query()->with(['company', 'supplier', 'items.product'])->findOrFail($purchase);

        $missing = $this->documentMissingReason($record, $type);
        if ($missing !== null) {
            return $this->refused($missing);
        }

        $this->purchaseWorkflow->ensureDocumentNumber($record, $type);

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $record->purchase_number) ?: 'purchase';

        // The PI also as a Word file (owner 2026-12-13), to change a line before it goes to the bank.
        if ($format === 'docx' && $type === 'pi') {
            return response(app(ProformaInvoiceDocx::class)->make($record->fresh(['company', 'supplier', 'items.product'])), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Disposition' => 'attachment; filename="'.$safeName.'-pi.docx"',
            ]);
        }

        $bytes = Pdf::loadView("purchases.documents.{$type}", [
            'purchase' => $record,
            'company' => $this->settings->profile($record->company),
            'companyRecord' => $record->company,
            'supplier' => $record->supplier,
            'companySignaturePath' => $this->settings->documentImagePath($record->company?->signature_path, $record->company),
            'supplierSignaturePath' => $this->settings->documentImagePath($record->supplier?->signature_path, $record->company),
        ])->setPaper('a4')->output();

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'-'.$type.'.pdf"',
        ]);
    }

    /**
     * The PI's own details (owner 2026-12-13): PI no. and date, freight, country of origin, and the
     * USD price and HS code of each item. Without the USD prices the PI and the bank letter show 0.
     */
    public function piDetails(Request $request, Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
        try {
            $data = $request->validate([
                'pi_number' => ['nullable', 'string', 'max:255'],
                'pi_date' => ['nullable', 'date'],
                'freight_usd' => ['nullable', 'numeric', 'min:0'],
                'country_of_origin' => ['nullable', 'string', 'max:255'],
                'items' => ['nullable', 'array', 'max:100'],
                'items.*.id' => ['required', 'integer'],
                'items.*.fob_unit_price_usd' => ['nullable', 'numeric', 'min:0'],
                'items.*.hs_code' => ['nullable', 'string', 'max:50'],
            ]);
        } catch (ValidationException $exception) {
            return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the PI details.'));
        }

        $record = Purchase::query()->with('items')->findOrFail($purchase);
        if ($record->status === Purchase::STATUS_CANCELLED) {
            return $this->refused(__('Cancelled purchases cannot be updated.'));
        }

        DB::transaction(function () use ($record, $data): void {
            $updates = [];
            foreach (['pi_number', 'country_of_origin'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = filled($data[$field]) ? trim((string) $data[$field]) : null;
                }
            }
            if (array_key_exists('pi_date', $data)) {
                $updates['pi_date'] = $data['pi_date'] ?: null;
            }
            if (array_key_exists('freight_usd', $data)) {
                $updates['freight_usd'] = $data['freight_usd'] !== null && $data['freight_usd'] !== '' ? round((float) $data['freight_usd'], 2) : null;
            }
            if ($updates !== []) {
                $record->forceFill($updates)->saveQuietly();
            }

            foreach ($data['items'] ?? [] as $row) {
                $item = $record->items->firstWhere('id', (int) $row['id']);
                if (! $item) {
                    continue;
                }
                $item->forceFill([
                    'fob_unit_price_usd' => isset($row['fob_unit_price_usd']) && $row['fob_unit_price_usd'] !== '' ? round((float) $row['fob_unit_price_usd'], 2) : null,
                    'hs_code' => filled($row['hs_code'] ?? null) ? trim((string) $row['hs_code']) : null,
                ])->saveQuietly();
            }
        });

        return response()->json([
            'ok' => true,
            'message' => __('PI details saved.'),
            ...$this->detailPayload($company, $user, $record->fresh()->load($this->detailRelations()), $can),
        ]);
    }

    /** The bank request letter (LC opening / TT payment) as a PDF or Word file. */
    public function bankLetter(Request $request, int $purchase): Response
    {
        $letters = app(BankRequestLetter::class);

        try {
            $data = $request->validate([...$letters->rules(), 'format' => ['nullable', 'string', Rule::in(BankRequestLetter::FORMATS)]]);
        } catch (ValidationException $exception) {
            return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please check the letter fields.'));
        }

        $record = Purchase::query()->findOrFail($purchase);
        if ($record->status === Purchase::STATUS_CANCELLED) {
            return $this->refused(__('Cancelled purchases cannot be updated.'));
        }

        try {
            [$bytes, $name, $mime] = $letters->make($record, $data, (string) ($data['format'] ?? 'pdf'));
        } catch (ValidationException $exception) {
            return $this->refused(collect($exception->errors())->flatten()->first() ?? __('The letter could not be made.'));
        }

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Sea or air (owner 2026-12-10); only before the goods leave China. */
    public function transportMode(Request $request, Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
        $record = Purchase::query()->findOrFail($purchase);

        try {
            $this->purchaseWorkflow->changeTransportMode($record, (string) $request->input('transport_mode', ''));
        } catch (ValidationException $exception) {
            return $this->refused(collect($exception->errors())->flatten()->first() ?? __('Please choose sea or air.'));
        }

        return $this->fresh($company, $user, $record, $can);
    }

    /**
     * LC or TT: written into the purchase's own "Payment Method" field with the ERP's wording,
     * so the PI prints it as before. A typed text wins over the two presets.
     */
    public function paymentTerms(Request $request, Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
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

        return $this->fresh($company, $user, $record, $can);
    }

    /** Upload a journey paper (LC copy, TT copy, factory documents, other) from the camera or a file. */
    public function uploadPaper(Request $request, Company $company, User $user, int $purchase, ImportPermissions $can): JsonResponse
    {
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

        $read = $this->readUpload($request, 'paper');
        if ($read instanceof JsonResponse) {
            return $read;
        }
        [$name, $mime, $bytes] = $read;

        try {
            $this->papers->storePurchasePaper(
                $company, (int) $user->getKey(), $record, (string) $data['kind'], $name, $mime, $bytes,
                filled($data['label'] ?? null) ? trim((string) $data['label']) : null,
            );
        } catch (ValidationException $exception) {
            return $this->refused(collect($exception->errors())->flatten()->first() ?? __('The paper could not be saved.'));
        }

        $matched = $this->papers->lastMatched;

        return response()->json([
            'ok' => true,
            'message' => $matched !== []
                ? __('Paper checked and saved. Found on it: :facts.', ['facts' => implode(', ', $matched)])
                : __('Paper saved.'),
            'checked' => $matched,
            ...$this->detailPayload($company, $user, $record->fresh()->load($this->detailRelations()), $can),
        ], 201);
    }

    public function downloadPaper(Company $company, int $purchase, int $attachment): Response
    {
        $record = Purchase::query()->findOrFail($purchase);

        return $this->paperResponse($company, $record, $attachment);
    }

    /** One journey paper of a purchase as a download (also from an LC file's page). */
    public function paperResponse(Company $company, Purchase $purchase, int $attachment): Response
    {
        $item = $purchase->attachments()->whereKey($attachment)->first();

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
    }

    /**
     * The uploaded file as [name, mime, bytes], its name ending in the extension the bytes
     * show (as the app's camera files have none), or the refusal.
     *
     * @return array{0: string, 1: string, 2: string}|JsonResponse
     */
    public function readUpload(Request $request, string $fallbackName): array|JsonResponse
    {
        $uploaded = $request->file('file');
        $bytes = $uploaded->get();
        if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > PurchaseAttachment::MAX_BYTES) {
            return $this->refused(__('Please upload a PDF, JPG or PNG file up to 10 MB.'));
        }

        $ext = strtolower((string) ($uploaded->guessExtension() ?: $uploaded->getClientOriginalExtension() ?: 'pdf'));
        if (! in_array($ext, ImportPapers::EXTENSIONS, true)) {
            return $this->refused(__('Only PDF, JPG and PNG files are allowed.'));
        }

        $filename = Str::limit(trim((string) $uploaded->getClientOriginalName()) ?: ($fallbackName.'.'.$ext), 240, '');
        $name = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) === $ext ? $filename : $filename.'.'.$ext;
        $mime = (string) ($uploaded->getMimeType() ?: ($ext === 'pdf' ? 'application/pdf' : 'image/jpeg'));

        return [$name, $mime, $bytes];
    }

    /** Stores one journey paper (ImportPapers); an LC copy moves the LC file to "LC opened". */
    public function storeJourneyPaper(Company $company, User $user, Purchase $purchase, string $kind, string $filename, string $mime, string $ext, string $bytes, ?string $label = null, ?int $emailAttachmentId = null): PurchaseAttachment
    {
        $name = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) === $ext ? $filename : $filename.'.'.$ext;

        return $this->papers->storePurchasePaper($company, (int) $user->getKey(), $purchase, $kind, $name, $mime, $bytes, $label, $emailAttachmentId);
    }

    // ------------------------------------------------------------------ Payloads

    /** @return list<string> */
    public function detailRelations(): array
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

    /** @return array<string, mixed> */
    public function rowPayload(Company $company, Purchase $purchase): array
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
    public function detailPayload(Company $company, User $user, Purchase $purchase, ImportPermissions $can): array
    {
        $status = (string) $purchase->status;
        $canUpdate = $user->hasPermission($can->update);
        $allowed = $canUpdate ? ($purchase->transitions()[$status] ?? []) : [];
        $nextKey = $canUpdate ? $purchase->nextStatus() : null;
        $canCancel = $canUpdate && ! in_array($status, [Purchase::STATUS_RECEIVED, Purchase::STATUS_CANCELLED], true);
        $flow = $purchase->flow();
        $flowIndex = array_search($status, $flow, true);
        $stepIndex = $flowIndex === false ? 0 : ($flowIndex + 1);
        $totalSteps = count($flow);
        $progress = $stepIndex > 0 ? (int) round(($stepIndex / $totalSteps) * 100) : 0;

        $lcFile = $purchase->lcFile;
        $tradeOpen = $user->hasPermission('trade.lc') && $company->tradePortalIsOn();
        $showLc = $lcFile !== null && $tradeOpen;

        $latestByStep = $purchase->latestStepTransitions();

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
            'needs_bank_copy' => $status === Purchase::STATUS_FACTORY_PICKUP
                && ! $purchase->attachments->contains(fn (PurchaseAttachment $a): bool => in_array($a->kind, [PurchaseAttachment::KIND_LC_COPY, PurchaseAttachment::KIND_TT_COPY], true)),
            'bank_letter' => app(BankRequestLetter::class)->payload($purchase),
            'next_status' => $nextKey !== null ? [
                'key' => $nextKey,
                'label' => __(Purchase::STATUSES[$nextKey] ?? ucfirst($nextKey)),
            ] : null,
            'allowed_transitions' => array_values(array_map(fn (string $s): array => [
                'key' => $s,
                'label' => __(Purchase::STATUSES[$s] ?? ucfirst($s)),
            ], $allowed)),
            'shipment_statuses' => $this->choiceList(Shipment::STATUSES),
            'flow' => array_values(array_map(function (string $step, int $idx) use ($purchase, $canUpdate, $flowIndex, $latestByStep): array {
                $t = $latestByStep[$step] ?? null;
                $day = $purchase->stepDate($step);

                return [
                    'step_number' => $idx + 1,
                    'key' => $step,
                    'label' => __(Purchase::STATUSES[$step] ?? ucfirst($step)),
                    'done' => $flowIndex !== false && $idx <= $flowIndex,
                    'current' => $flowIndex !== false && $idx === $flowIndex,
                    'changed_by' => $t?->changedBy?->name,
                    'changed_at' => $t ? $this->stepTime($t) : $day,
                    // The step's day, to fill the date box when it is corrected.
                    'date' => $day,
                    'can_edit' => $canUpdate && $purchase->hasReachedStep($step),
                    'note' => $t?->note,
                    // Which papers belong to this step (PI, LC / TT, factory documents, PL).
                    'papers' => self::STEP_PAPERS[$step] ?? [],
                ];
            }, $flow, array_keys($flow))),
            'history' => $purchase->statusTransitions
                ->sortByDesc(fn (PurchaseStatusTransition $t): array => [$t->happenedAt()?->getTimestamp() ?? 0, $t->getKey()])
                ->values()
                ->map(fn (PurchaseStatusTransition $t): array => [
                    'id' => (int) $t->getKey(),
                    'from_status' => $t->from_status,
                    'from_label' => $t->from_status ? __(Purchase::STATUSES[$t->from_status] ?? ucfirst($t->from_status)) : null,
                    'to_status' => (string) $t->to_status,
                    'to_label' => __(Purchase::STATUSES[$t->to_status] ?? ucfirst((string) $t->to_status)),
                    'note' => $t->note,
                    'changed_by' => $t->changedBy?->name,
                    'created_at' => $this->stepTime($t),
                ])->all(),
            'documents' => array_values(array_map(function (string $type) use ($purchase): array {
                $missing = $this->documentMissingReason($purchase, $type);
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
                'fob_unit_price_usd' => $item->fob_unit_price_usd !== null ? $this->decimal($item->fob_unit_price_usd) : null,
                'hs_code' => $item->hs_code ?: $item->product?->hs_code,
            ])->values()->all(),
            'pi_number' => $purchase->pi_number,
            'pi_date' => $purchase->pi_date?->toDateString(),
            'freight_usd' => $purchase->freight_usd !== null ? $this->decimal($purchase->freight_usd) : null,
            'pi_total_usd' => $this->decimal($purchase->cfrTotalUsd()),
            'email_drafts' => $this->emailDrafts($company, $purchase),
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
    public function paymentRoute(Purchase $purchase): ?string
    {
        $text = (string) $purchase->payment_method_summary;

        return match (true) {
            $purchase->lcFile !== null, (bool) preg_match('/\bL\/?C\b/i', $text) => 'lc',
            (bool) preg_match('/\bT\/?T\b/i', $text) => 'tt',
            default => null,
        };
    }

    /**
     * Ready-made e-mail text for each paper (English, like the papers): the app opens the phone's
     * own mail app with it, and the person picks the account and the address there.
     *
     * @return array<string, array{subject: string, body: string}>
     */
    public function emailDrafts(Company $company, Purchase $purchase): array
    {
        $pi = $purchase->pi_number ?: $purchase->purchase_number;
        $supplier = (string) ($purchase->supplier?->company_name ?: $purchase->supplier?->name);
        $usd = number_format($purchase->cfrTotalUsd(), 2);
        $sign = "\n\nRegards,\n".$company->name;

        return [
            'pi' => [
                'subject' => "Proforma Invoice {$pi} - {$supplier}",
                'body' => "Dear Sir,\n\nPlease find attached the Proforma Invoice {$pi} from {$supplier} for USD {$usd}.".$sign,
            ],
            'pl' => [
                'subject' => 'Packing List '.($purchase->pl_number ?: $purchase->purchase_number)." - PI {$pi}",
                'body' => "Dear Sir,\n\nPlease find attached the Packing List of our import against PI {$pi} ({$supplier}).".$sign,
            ],
            'ci' => [
                'subject' => 'Commercial Invoice '.($purchase->ci_number ?: $purchase->purchase_number)." - PI {$pi}",
                'body' => "Dear Sir,\n\nPlease find attached the Commercial Invoice of our import against PI {$pi} ({$supplier}).".$sign,
            ],
            'bank_letter_lc' => [
                'subject' => "Request for Opening L/C against PI {$pi} for USD {$usd}",
                'body' => "Muhtaram,\nAsslamu alaikum.\n\nPlease find attached our request letter for opening an L/C against PI {$pi} for USD {$usd} in favor of {$supplier}, with the Proforma Invoice.\n\nMa-assalam,\n".$company->name,
            ],
            'bank_letter_tt' => [
                'subject' => "Request for TT Payment against PI {$pi} for USD {$usd}",
                'body' => "Muhtaram,\nAsslamu alaikum.\n\nPlease find attached our request letter for the advance TT payment of USD {$usd} to {$supplier} against PI {$pi}, with the Proforma Invoice.\n\nMa-assalam,\n".$company->name,
            ],
        ];
    }

    /** The answer to a move that did not say it goes without the bank's copy. */
    public static function bankCopyMissingMessage(): string
    {
        return __('No LC or TT copy is saved yet. Upload it, or choose to move without it.');
    }

    /** Who took a purchase past factory pickup with no LC or TT copy, for the audit log. */
    public function recordBankCopySkipped(Purchase $purchase, string $to): void
    {
        app(AuditLogService::class)->record('purchase.bank_copy_skipped', $purchase, null, ['to' => $to]);
    }

    /** At factory pickup, with no LC or TT copy saved yet, the next step asks for it first. */
    public function needsBankCopy(Purchase $purchase): bool
    {
        return $purchase->status === Purchase::STATUS_FACTORY_PICKUP
            && ! $purchase->attachments()->whereIn('kind', [PurchaseAttachment::KIND_LC_COPY, PurchaseAttachment::KIND_TT_COPY])->exists();
    }

    public function documentMissingReason(Purchase $purchase, string $type): ?string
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

    /** The step's date and time for the app; a back-dated step has its date only. */
    protected function stepTime(PurchaseStatusTransition $transition): ?string
    {
        return $transition->isBackDated()
            ? $transition->happened_on->toDateString()
            : $transition->created_at?->toDateTimeString();
    }

    protected function fresh(Company $company, User $user, Purchase $record, ImportPermissions $can): JsonResponse
    {
        return response()->json(['ok' => true, ...$this->detailPayload($company, $user, $record->fresh()->load($this->detailRelations()), $can)]);
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    public function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    /**
     * @param  array<string, string>  $map
     * @return list<array{key: string, label: string}>
     */
    public function choiceList(array $map): array
    {
        return array_values(array_map(fn (string $key, string $label): array => [
            'key' => $key,
            'label' => __($label),
        ], array_keys($map), array_values($map)));
    }

    public function refused(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }

    public function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }

    public function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
