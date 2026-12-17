<?php

namespace App\Services\NoorImport\Importers;

use App\Models\FormLead;
use App\Services\Crm\FormLeadService;
use App\Services\NoorImport\Concerns\ReadsOldRows;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\StaffMap;
use App\Support\StorefrontApi\Phone;

/**
 * The website's unfinished forms (`FormLead`) become CRM → Unfinished forms (step 1b import).
 *
 * - The status keeps its name (lower case). A form still "CAPTURED" on the old site is long past its 15 minutes, so it
 *   comes in as **Not sent**, marked as already notified: the import never raises a burst of old alerts.
 * - A form that led to a quotation request is tied to the lead that request became (run with `quote_request`).
 * - A form never converted and older than 90 days is left out, because the ERP removes such rows anyway.
 * - A form whose browser tab and form are already here (the website sends them to the ERP since step 1c) is kept as it is.
 */
class FormLeadImporter extends Importer
{
    use ReadsOldRows;

    public function entity(): string
    {
        return 'form_lead';
    }

    public function run(ImportContext $context): void
    {
        $staff = new StaffMap($context);
        $old = 0;

        foreach ($context->export->rows('FormLead') as $row) {
            $id = (string) ($row['id'] ?? '');
            $captureKey = $this->text($row['captureKey'] ?? null, 64);
            $formId = $this->text($row['formId'] ?? null, 40);

            if ($id === '' || $captureKey === null || $formId === null) {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $status = $this->status($context, $row);
            $createdAt = $this->date($row['createdAt'] ?? null) ?? now();

            if ($status !== FormLead::STATUS_CONVERTED && $createdAt->lt(now()->subDays(FormLeadService::RETENTION_DAYS))) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);
                $old++;

                continue;
            }

            $existing = FormLead::query()->withTrashed()->where('capture_key', $captureKey)->where('form_id', $formId)->first();

            if ($existing !== null) {
                $context->remember($this->entity(), $id, $existing);
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $this->create($context, $id, function () use ($context, $row, $captureKey, $formId, $status, $createdAt, $staff): FormLead {
                $updatedAt = $this->date($row['updatedAt'] ?? null) ?? $createdAt;
                $contactedBy = $staff->userId($row['contactedBy'] ?? null);
                $note = $this->text($row['note'] ?? null);
                $label = $staff->label($row['contactedBy'] ?? null);

                if ($label !== null && $contactedBy === null) {
                    $note = trim(($note ?? '')."\n".'Contacted on the old website by '.$label);
                }

                $formLead = new FormLead([
                    'capture_key' => $captureKey,
                    'form_id' => $formId,
                    'phone' => $this->text(Phone::normalize((string) ($row['phone'] ?? '')), 30),
                    'email' => $this->text($row['email'] ?? null, 190),
                    'name' => $this->text($row['name'] ?? null, 120),
                    'location' => $this->text($row['location'] ?? null, 150),
                    'product_id' => $this->knownId($context, 'product', $row['productId'] ?? null),
                    'product_name' => $this->text($row['productName'] ?? null, 150),
                    'page_path' => $this->text($row['pagePath'] ?? null, 300),
                    'locale' => $this->text($row['locale'] ?? null, 5),
                    'utm_source' => $this->text($row['utmSource'] ?? null, 120),
                    'utm_medium' => $this->text($row['utmMedium'] ?? null, 120),
                    'utm_campaign' => $this->text($row['utmCampaign'] ?? null, 120),
                    'ip_hash' => $this->text($row['ipHash'] ?? null, 64),
                    'user_agent' => $this->text($row['userAgent'] ?? null, 190),
                    'status' => $status,
                    'known_customer' => (bool) ($row['knownCustomer'] ?? false),
                    'lead_id' => $this->knownId($context, 'quote_request', $row['quoteId'] ?? null),
                    // Never alert again for an old form: it is marked as told (or as the old site's own alert).
                    'notified_at' => $this->date($row['notifiedAt'] ?? null) ?? ($status === FormLead::STATUS_ABANDONED ? $updatedAt : null),
                    'contacted_by' => $contactedBy,
                    'contacted_at' => $status === FormLead::STATUS_CONTACTED || $label !== null ? $updatedAt : null,
                    'note' => $note === '' ? null : $note,
                ]);
                $formLead->created_at = $createdAt;
                $formLead->updated_at = $updatedAt;
                $formLead->save();

                return $formLead;
            });
        }

        if ($old > 0) {
            $context->report->note($this->entity(), __(':count unfinished forms older than 90 days and never sent were left out (the ERP removes such forms after 90 days).', ['count' => $old]));
        }

        $staff->noteMissing($this->entity());
    }

    /** @param array<string, mixed> $row */
    private function status(ImportContext $context, array $row): string
    {
        $status = strtolower(trim((string) ($row['status'] ?? 'CAPTURED')));

        if ($status === FormLead::STATUS_CAPTURED) {
            return FormLead::STATUS_ABANDONED;
        }

        if (! array_key_exists($status, FormLead::STATUSES)) {
            $context->report->note($this->entity(), __('Unfinished form :id has the status ":status", which is not known: imported as "not sent".', ['id' => (string) ($row['id'] ?? ''), 'status' => $status]));

            return FormLead::STATUS_ABANDONED;
        }

        return $status;
    }
}
