<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\AttentionItem;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadItem;
use App\Services\Crm\AttentionQueueService;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use App\Support\StorefrontApi\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The website's quote requests (Quote) become CRM leads (source "website") following tasneem-mapping.md: the website's
 * `TK-QUOTE-…` id is the lead's `external_reference` (so "track my quote" still finds it), the ERP gives its own `Q-`
 * number, the machine asked for is one request item, and the form's other answers are the request details with the
 * form's own labels.
 *
 * - The website already sent most requests to the ERP (`POST /leads` with the same external_reference). Such a lead
 *   (Trash counts) is kept, its status untouched; only its empty company name, request details and items are filled.
 * - Status: new / contacted / quoted keep their name. **closed** is an open owner question (won or lost?): each closed
 *   request waits in the review file, where the owner sets "confirm": true and "status": "won" or "lost".
 * - The staff's notes (`adminNotes`) become a line in the history; a request still "new" goes on Needs attention with
 *   its real age, as the Noor Solar import does. `whatsappUrl` and the ERP sync fields are not moved.
 */
class QuoteImporter extends TasneemImporter
{
    private const STATUSES = ['new' => 'new', 'contacted' => 'contacted', 'quoted' => 'quoted'];

    private const CLOSED = ['won', 'lost'];

    /** Old column => the label the website's form used (app/api/quote/route.ts). */
    private const DETAILS = [
        'machineType' => 'Machine Type',
        'gauge' => 'Gauge',
        'cylinderDiameter' => 'Cylinder Diameter',
        'feederCount' => 'Feeders',
        'productionTarget' => 'Production Target',
        'preferredBrand' => 'Preferred Brand',
        'deliveryRequirement' => 'Delivery Requirement',
    ];

    public function entity(): string
    {
        return 'quote';
    }

    public function run(ImportContext $context): void
    {
        $machines = collect(array_merge($this->export($context)->rows('Machine'), $this->export($context)->items('staticMachines')))
            ->keyBy(fn (array $row): string => (string) ($row['id'] ?? ''));
        $target = app(AttentionQueueService::class)->responseTargetMinutes($context->company);
        $waiting = 0;
        $completed = 0;

        foreach ($context->export->rows('Quote') as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($id === '' || $name === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $item = $this->item($context, $row, $machines->all());
            $present = Lead::query()->withTrashed()->where('external_reference', Str::limit($id, 190, ''))->first();

            if ($present !== null) {
                $completed += $this->complete($present, $row, $item) ? 1 : 0;
                $context->remember($this->entity(), $id, $present);
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $status = $this->status($context, $row, $id, $name);

            if ($status === null) {
                continue;
            }

            $lead = $this->create($context, $id, fn (): Lead => $this->make($row, $id, $name, $status, $item, $target));

            if ($lead !== null) {
                $context->report->count('quote_item', ImportReport::CREATED, $item !== null ? 1 : 0);
                $waiting += $status === 'new' ? 1 : 0;
            }
        }

        if ($completed > 0) {
            $context->report->note($this->entity(), __(':count requests were already in the ERP (the website had sent them): their empty company, details and items were filled, nothing else changed.', ['count' => $completed]));
        }

        if ($waiting > 0) {
            $context->report->note($this->entity(), __(':count requests are still "new" on the old site: they are on Needs attention now, with their real age.', ['count' => $waiting]));
        }
    }

    /**
     * The ERP status, or null when the row waits for the owner (a closed request without a confirmed won / lost).
     *
     * @param  array<string, mixed>  $row
     */
    private function status(ImportContext $context, array $row, string $id, string $name): ?string
    {
        $status = strtolower(trim((string) ($row['status'] ?? 'new')));

        if (isset(self::STATUSES[$status])) {
            return self::STATUSES[$status];
        }

        if ($status !== 'closed') {
            $context->report->note($this->entity(), __('Request :reference has the status ":status", which is not known: imported as "new".', ['reference' => $id, 'status' => $status]));

            return 'new';
        }

        $confirmed = $context->confirmed($this->entity(), $id);
        $choice = strtolower(trim((string) $context->choice($this->entity(), $id, 'status')));
        $label = trim($id.' — '.$name.', '.($row['company'] ?? '').', '.($row['machineName'] ?? $row['machineType'] ?? '').', '.substr((string) ($row['submittedAt'] ?? $row['createdAt'] ?? ''), 0, 10))
            .' (closed on the old site: set "status" to "won" or "lost")';
        $context->report->review($this->entity(), $id, $label, $confirmed, ['status' => in_array($choice, self::CLOSED, true) ? $choice : null]);

        if ($confirmed && in_array($choice, self::CLOSED, true)) {
            return $choice;
        }

        if ($confirmed) {
            $context->report->note($this->entity(), __('Request :reference is confirmed but has no "status" of "won" or "lost" in the review file: not imported.', ['reference' => $id]));
        }

        $context->report->count($this->entity(), ImportReport::UNCONFIRMED);

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{product_id: ?int, name: string, quantity: ?string}|null  $item
     */
    private function make(array $row, string $id, string $name, string $status, ?array $item, int $target): Lead
    {
        $createdAt = $this->date($row['submittedAt'] ?? null) ?? $this->date($row['createdAt'] ?? null) ?? now();

        $lead = new Lead([
            'name' => Str::limit($name, 255, ''),
            'phone' => Str::limit(Phone::normalize((string) ($row['phoneOrWhatsApp'] ?? '')) ?: trim((string) ($row['phoneOrWhatsApp'] ?? '')), 40, ''),
            'email' => filter_var(trim((string) ($row['email'] ?? '')), FILTER_VALIDATE_EMAIL) ? trim((string) $row['email']) : null,
            'company_name' => $this->text($row['company'] ?? null, 255),
            'quantity_note' => $item === null ? $this->text($row['quantity'] ?? null, 255) : null,
            'source' => 'website',
            'external_reference' => Str::limit($id, 190, ''),
            'status' => $status,
            'interest' => $item !== null ? ($item['quantity'] !== null ? $item['name'].' × '.$item['quantity'] : $item['name']) : $this->text($row['machineType'] ?? null),
            'note' => $this->text($row['message'] ?? null),
            'request_details' => $this->details($row),
        ]);
        $lead->created_at = $createdAt;
        $lead->save();

        if ($item !== null) {
            LeadItem::query()->create($item + ['lead_id' => $lead->getKey(), 'sort_order' => 0, 'model' => null, 'unit_note' => null]);
        }

        $notes = $this->text($row['adminNotes'] ?? null);

        if ($notes !== null) {
            $activity = new LeadActivity(['lead_id' => $lead->getKey(), 'type' => 'note', 'note' => 'Staff notes from the old website: '.$notes]);
            $activity->created_at = $createdAt;
            $activity->save();
        }

        if ($status === 'new') {
            $this->attention($lead, $createdAt, $target);
        }

        return $lead;
    }

    /**
     * A lead the website had already sent: only its empty parts are filled.
     *
     * @param  array<string, mixed>  $row
     * @param  array{product_id: ?int, name: string, quantity: ?string}|null  $item
     */
    private function complete(Lead $lead, array $row, ?array $item): bool
    {
        $changed = false;

        if (blank($lead->company_name) && ($company = $this->text($row['company'] ?? null, 255)) !== null) {
            $lead->company_name = $company;
            $changed = true;
        }

        if (blank($lead->request_details) && ($details = $this->details($row)) !== null) {
            $lead->request_details = $details;
            $changed = true;
        }

        if ($changed) {
            // saveQuietly: filling the old request must not tell the website its status changed.
            $lead->saveQuietly();
        }

        if ($item !== null && ! $lead->items()->exists()) {
            LeadItem::query()->create($item + ['lead_id' => $lead->getKey(), 'sort_order' => 0, 'model' => null, 'unit_note' => null]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * The machine asked for, as one request item, or null when the request named none.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, array<string, mixed>>  $machines
     * @return array{product_id: ?int, name: string, quantity: ?string}|null
     */
    private function item(ImportContext $context, array $row, array $machines): ?array
    {
        $machineId = trim((string) ($row['machineId'] ?? ''));
        $name = $this->text($row['machineName'] ?? null, 255)
            ?? ($machineId !== '' ? $this->text($machines[$machineId]['name'] ?? null, 255) : null);

        if ($name === null) {
            return null;
        }

        $known = $machineId !== '' ? $context->known('product', $machineId) : null;

        return [
            'product_id' => $known?->record_id !== null ? (int) $known->record_id : null,
            'name' => $name,
            'quantity' => $this->text($row['quantity'] ?? null, 60),
        ];
    }

    /** @param array<string, mixed> $row @return list<array{label: string, value: string}>|null */
    private function details(array $row): ?array
    {
        $details = [];

        foreach (self::DETAILS as $column => $label) {
            $value = $this->text($row[$column] ?? null, 500);

            if ($value !== null) {
                $details[] = ['label' => $label, 'value' => $value];
            }
        }

        return $details === [] ? null : $details;
    }

    private function attention(Lead $lead, Carbon $createdAt, int $target): void
    {
        AttentionItem::query()->create([
            'kind' => 'website_lead',
            'lead_id' => $lead->getKey(),
            'reason' => 'website_lead',
            'note' => Str::limit(trim(($lead->interest ?: $lead->note) ?? ''), 250, '') ?: null,
            'opened_at' => $createdAt,
            'due_at' => $target > 0 ? $createdAt->copy()->addMinutes($target) : null,
        ]);
    }
}
