<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontPortalRequest;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\FillsEmptySettings;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The guest-post portal: its settings (PortalSettings: open or not, the site's domain rating and when it was checked,
 * the contacts) go to the Next.js site row, filling only what is empty there (counted under "portal"); its requests
 * (PortalRequest) become guest-post requests with their status and the staff's notes (counted under "portal_request").
 * The portal's page texts (`portalContent`) stay in the website's code.
 */
class PortalImporter extends TasneemImporter
{
    use FillsEmptySettings;

    public const REQUESTS = 'portal_request';

    public function entity(): string
    {
        return 'portal';
    }

    public function run(ImportContext $context): void
    {
        $settings = $context->export->rows('PortalSettings');

        if ($settings !== [] && ($setting = $this->setting($context)) !== null) {
            $row = $settings[0];
            $this->fill($context, $setting, 'portal_is_open', (bool) ($row['isOpen'] ?? false));
            $this->fill($context, $setting, 'portal_domain_rating', isset($row['dr']) && is_numeric($row['dr']) ? max(0, min(100, (int) $row['dr'])) : null);
            $this->fill($context, $setting, 'portal_dr_checked_at', $this->date($row['drCheckedAt'] ?? null)?->toDateString());
            $this->fill($context, $setting, 'portal_contact_phone', $row['contactPhone'] ?? null, 40);
            $this->fill($context, $setting, 'portal_contact_whatsapp', $row['contactWhatsapp'] ?? null, 40);
            $this->fill($context, $setting, 'portal_contact_email', $row['contactEmail'] ?? null, 191);
            $this->saveSetting($context, $setting);
        }

        $this->requests($context);
    }

    private function requests(ImportContext $context): void
    {
        foreach ($context->export->rows('PortalRequest') as $row) {
            $id = (string) ($row['id'] ?? '');

            if ($id === '') {
                continue;
            }

            if ($context->known(self::REQUESTS, $id) !== null) {
                $context->report->count(self::REQUESTS, ImportReport::EXISTING);

                continue;
            }

            $service = (string) ($row['service'] ?? '');

            if (! array_key_exists($service, StorefrontPortalRequest::SERVICES)) {
                $context->report->count(self::REQUESTS, ImportReport::SKIPPED);
                $context->report->note(self::REQUESTS, __('Guest-post request :id asks for ":service", which the ERP does not know: not imported.', ['id' => $id, 'service' => $service]));

                continue;
            }

            $status = (string) ($row['status'] ?? StorefrontPortalRequest::STATUS_NEW);

            if (! array_key_exists($status, StorefrontPortalRequest::STATUSES)) {
                $context->report->note(self::REQUESTS, __('Guest-post request :id has the status ":status", which is not known: imported as "new".', ['id' => $id, 'status' => $status]));
                $status = StorefrontPortalRequest::STATUS_NEW;
            }

            try {
                $request = \Illuminate\Support\Facades\DB::transaction(function () use ($row, $service, $status): StorefrontPortalRequest {
                    $request = new StorefrontPortalRequest([
                        'service' => $service,
                        'name' => Str::limit(trim((string) ($row['name'] ?? '')), 100, ''),
                        'email' => Str::limit(trim((string) ($row['email'] ?? '')), 190, ''),
                        'phone' => Str::limit(trim((string) ($row['phone'] ?? '')), 40, ''),
                        'site_url' => Str::limit(trim((string) ($row['siteUrl'] ?? '')), 500, ''),
                        'site_dr' => isset($row['siteDr']) && is_numeric($row['siteDr']) ? max(0, min(100, (int) $row['siteDr'])) : null,
                        'niche' => $this->text($row['niche'] ?? null, 120),
                        'target_url' => $this->text($row['targetUrl'] ?? null, 500),
                        'anchor_text' => $this->text($row['anchorText'] ?? null, 150),
                        'message' => trim((string) ($row['message'] ?? '')),
                        'status' => $status,
                        'admin_notes' => $this->text($row['adminNotes'] ?? null),
                    ]);

                    if (($created = $this->date($row['createdAt'] ?? null)) !== null) {
                        $request->created_at = $created;
                    }

                    $request->save();

                    return $request;
                });

                $context->remember(self::REQUESTS, $id, $request);
                $context->report->count(self::REQUESTS, ImportReport::CREATED);
            } catch (\Throwable $exception) {
                $context->report->count(self::REQUESTS, ImportReport::FAILED);
                $context->report->note(self::REQUESTS, __('Row :id was not imported: :reason', ['id' => $id, 'reason' => Str::limit($exception->getMessage(), 200)]));
            }
        }
    }
}
