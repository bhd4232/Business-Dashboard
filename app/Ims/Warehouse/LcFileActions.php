<?php

namespace App\Ims\Warehouse;

use App\Models\Company;
use App\Models\LandedCostLine;
use App\Models\LcFile;
use App\Models\LcFileAttachment;
use App\Models\User;
use App\Services\CompanyStorageService;
use App\Services\LandedCostService;
use App\Services\LcFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * An LC file and its landed cost as the mobile app works them: the file (stages, papers,
 * scans), the next stage, the five papers as PDF, scan upload / download, and the landed
 * cost worksheet (cost lines, bank rate, apply to stock). Shared by the CEO Warehouse
 * (OfficeWarehouseController) and the Manager portal (OfficeTradeImportController); both
 * check "trade.lc" / "trade.landed_cost" as the web Trade pages, and the figures come from
 * LcFileService and LandedCostService (docs/mobile-app/MANAGER-PORTAL-PLAN.md §4).
 */
class LcFileActions
{
    public const LANDED_RELATIONS = ['purchase.supplier:id,name', 'purchase.items.product:id,name,cost_price', 'landedCostLines'];

    public function __construct(
        protected LcFileService $lcFileService,
        protected LandedCostService $landedCostService,
        protected CompanyStorageService $storage,
        protected ImportPapers $papers,
        protected ImportJourneyActions $journey,
    ) {}

    // ------------------------------------------------------------------ The file

    public function show(Company $company, User $user, int $lcFile): JsonResponse
    {
        $record = LcFile::query()->with($this->detailRelations())->findOrFail($lcFile);

        return response()->json(['ok' => true, ...$this->detailPayload($company, $user, $record)]);
    }

    /** "Move to: …" (ViewLcFile): the next stage, nothing after the last one. */
    public function nextStage(Company $company, User $user, int $lcFile): JsonResponse
    {
        $record = LcFile::query()->with($this->detailRelations())->findOrFail($lcFile);

        if ($record->nextStage() === null) {
            return $this->journey->refused(__('This LC file is already at its final stage.'));
        }

        $this->lcFileService->nextStage($record);

        return response()->json(['ok' => true, 'message' => __('Stage changed'), ...$this->detailPayload($company, $user, $record->fresh()->load($this->detailRelations()))]);
    }

    /** "Upload scan" (ViewLcFile): a PDF / JPG / PNG on the LC file, stored by ImportPapers as on the web. */
    public function uploadScan(Request $request, Company $company, User $user, int $lcFile): JsonResponse
    {
        $record = LcFile::query()->findOrFail($lcFile);

        try {
            $data = $request->validate([
                'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
                'label' => ['nullable', 'string', 'max:150'],
            ]);
        } catch (ValidationException $exception) {
            return $this->journey->refused(collect($exception->errors())->flatten()->first() ?? __('Please upload a PDF, JPG or PNG file up to 10 MB.'));
        }

        $read = $this->journey->readUpload($request, 'lc-paper');
        if ($read instanceof JsonResponse) {
            return $read;
        }
        [$name, $mime, $bytes] = $read;

        try {
            $this->papers->storeLcScan($company, (int) $user->getKey(), $record, $name, $mime, $bytes, $data['label'] ?? null);
        } catch (ValidationException $exception) {
            return $this->journey->refused(collect($exception->errors())->flatten()->first() ?? __('Please upload a PDF, JPG or PNG file up to 10 MB.'));
        }

        return response()->json([
            'ok' => true,
            'message' => __('LC paper uploaded.'),
            ...$this->detailPayload($company, $user, $record->fresh()->load($this->detailRelations())),
        ], 201);
    }

    public function downloadScan(Company $company, int $lcFile, int $attachment): Response
    {
        $record = LcFile::query()->findOrFail($lcFile);
        $item = $record->attachments()->whereKey($attachment)->first();

        if (! $item) {
            return $this->journey->notFound();
        }

        $bytes = $this->storage->readPrivate($item->path, $company);
        if ($bytes === null) {
            return $this->journey->notFound();
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $item->filename) ?: 'lc-paper';

        return response($bytes, 200, [
            'Content-Type' => $item->mime ?: 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** One of the five papers as a PDF (LcFileService::paperPdf(), the web's own views), or what is missing. */
    public function paper(int $lcFile, string $document): Response
    {
        if (! array_key_exists($document, LcFile::DOCUMENTS)) {
            return $this->journey->notFound();
        }

        $record = LcFile::query()->with(['purchase.supplier', 'purchase.company', 'purchase.items.product'])->findOrFail($lcFile);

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

        [$bytes, $filename] = $this->lcFileService->paperPdf($record, $document);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    // ------------------------------------------------------------------ Landed cost

    public function landedCost(Company $company, int $lcFile): JsonResponse
    {
        $record = LcFile::query()->with(self::LANDED_RELATIONS)->findOrFail($lcFile);

        return response()->json(['ok' => true, ...$this->landedCostPayload($company, $record)]);
    }

    /** @param  array<string, mixed>  $data  kind, label, source, amount, paid_on, note */
    public function addCostLine(Company $company, int $lcFile, array $data): JsonResponse
    {
        $record = LcFile::query()->findOrFail($lcFile);

        try {
            $this->landedCostService->addLine($record, $data);
        } catch (ValidationException $exception) {
            return $this->journey->refused(collect($exception->errors())->flatten()->first() ?? __('Could not add cost line.'));
        }

        return response()->json(['ok' => true, 'message' => __('Cost added'), ...$this->landedCostPayload($company, $record->fresh()->load(self::LANDED_RELATIONS))]);
    }

    public function removeCostLine(Company $company, int $lcFile, int $line): JsonResponse
    {
        $record = LcFile::query()->findOrFail($lcFile);
        $costLine = $record->landedCostLines()->whereKey($line)->first();

        if (! $costLine) {
            return $this->journey->notFound();
        }

        $costLine->delete();

        return response()->json(['ok' => true, 'message' => __('Cost removed'), ...$this->landedCostPayload($company, $record->fresh()->load(self::LANDED_RELATIONS))]);
    }

    /** "Bank rate" (LandedCost::setRate): Taka per US Dollar; empty clears it. */
    public function setRate(Company $company, int $lcFile, ?float $rate): JsonResponse
    {
        $record = LcFile::query()->findOrFail($lcFile);

        try {
            $this->landedCostService->setRate($record, $rate);
        } catch (ValidationException $exception) {
            return $this->journey->refused(collect($exception->errors())->flatten()->first() ?? __('The rate must be more than zero.'));
        }

        return response()->json(['ok' => true, 'message' => __('Rate saved'), ...$this->landedCostPayload($company, $record->fresh()->load(self::LANDED_RELATIONS))]);
    }

    /** "Apply to stock buying price": each item's buying price becomes its landed cost per unit. */
    public function apply(Company $company, int $lcFile): JsonResponse
    {
        $record = LcFile::query()->with(['purchase.items.product', 'landedCostLines'])->findOrFail($lcFile);

        try {
            $changed = $this->landedCostService->applyToStock($record);
        } catch (ValidationException $exception) {
            return $this->journey->refused(collect($exception->errors())->flatten()->first() ?? __('There is no landed cost to apply yet.'));
        }

        return response()->json([
            'ok' => true,
            'changed_count' => $changed,
            'message' => __('Buying price updated for :count items', ['count' => $changed]),
            ...$this->landedCostPayload($company, $record->fresh()->load(self::LANDED_RELATIONS)),
        ]);
    }

    // ------------------------------------------------------------------ Payloads

    /** @return list<string> */
    public function detailRelations(): array
    {
        return [
            'purchase.supplier',
            'purchase.company',
            'purchase.items.product',
            'attachments.uploader:id,name',
        ];
    }

    /** @return array<string, mixed> */
    public function rowPayload(Company $company, LcFile $file): array
    {
        $keys = array_keys(LcFile::STAGES);
        $idx = array_search($file->stage, $keys, true);
        $step = $idx === false ? 1 : ($idx + 1);
        $total = count($keys);

        return [
            ...$this->journey->companyKeys($company),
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
            'lc_value_usd' => $this->journey->decimal($file->lcValue()),
            'vessel_name' => $file->vessel_name,
            'eta' => $file->eta?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function detailPayload(Company $company, User $user, LcFile $file): array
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

        $decimal = fn ($value): string => $this->journey->decimal($value);

        return [
            ...$this->journey->companyKeys($company),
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
            'lc_value_usd' => $decimal($file->lcValue()),
            'margin_percent' => $file->margin_percent !== null ? $decimal($file->margin_percent) : null,
            'margin_amount_bdt' => $file->margin_amount_bdt !== null ? $decimal($file->margin_amount_bdt) : null,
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
            'stage_options' => $this->journey->choiceList(LcFile::STAGES),
            'doc_status_options' => $this->journey->choiceList(LcFile::DOC_STATUSES),
            'papers' => $papers,
            'attachments' => $attachments,
        ];
    }

    /** @return array<string, mixed> */
    public function landedCostPayload(Company $company, LcFile $file): array
    {
        $sheet = $this->landedCostService->worksheet($file);
        $decimal = fn ($value): string => $this->journey->decimal($value);

        return [
            ...$this->journey->companyKeys($company),
            'lc_file_id' => (int) $file->getKey(),
            'purchase_number' => (string) ($file->purchase?->purchase_number ?? ''),
            'lc_number' => $file->purchase?->lc_number,
            'supplier_name' => (string) ($file->purchase?->supplier?->name ?? __('No supplier')),
            'rate' => $sheet['rate'] !== null ? number_format($sheet['rate'], 4, '.', '') : null,
            'goods_usd' => $decimal($sheet['goods_usd']),
            'goods_bdt' => $decimal($sheet['goods_bdt']),
            'goods_from' => $sheet['goods_from'],
            'costs' => $decimal($sheet['costs']),
            'total' => $decimal($sheet['total']),
            'quantity' => $sheet['quantity'],
            'per_unit' => $decimal($sheet['per_unit']),
            'applied_at' => $file->landed_cost_applied_at?->toDateTimeString(),
            'can_apply' => $sheet['total'] > 0 && $sheet['quantity'] > 0,
            'lines' => array_values(array_map(fn (LandedCostLine $line): array => [
                'id' => (int) $line->getKey(),
                'kind' => (string) $line->kind,
                'label' => $line->displayLabel(),
                'source' => (string) $line->source,
                'source_label' => LandedCostLine::sourceLabel($line->source),
                'amount' => $decimal($line->amount ?? 0),
                'paid_on' => $line->paid_on?->toDateString(),
                'note' => $line->note,
            ], $sheet['lines'])),
            'items' => array_values(array_map(fn (array $row): array => [
                'product' => (string) $row['product'],
                'quantity' => (int) $row['quantity'],
                'share' => $decimal($row['share']),
                'landed_total' => $decimal($row['landed_total']),
                'landed_unit' => $decimal($row['landed_unit']),
                'current_cost' => $decimal($row['current_cost']),
            ], $sheet['items'])),
            'kind_options' => array_values(array_map(fn (string $key, array $meta): array => [
                'key' => $key,
                'label' => __($meta[0]),
                'default_source' => $meta[1],
            ], array_keys(LandedCostLine::KINDS), array_values(LandedCostLine::KINDS))),
            'source_options' => $this->journey->choiceList(LandedCostLine::SOURCES),
        ];
    }
}
