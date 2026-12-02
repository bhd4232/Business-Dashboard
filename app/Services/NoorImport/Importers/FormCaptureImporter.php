<?php

namespace App\Services\NoorImport\Importers;

use App\Models\Lead;
use App\Models\Product;
use App\Models\WebsiteFormCapture;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Support\StorefrontApi\Phone;
use Illuminate\Support\Str;

/**
 * The website's unfinished-form log (`FormLead`, Noor Solar move, website main of 2026-12-01) becomes the ERP's
 * unfinished forms. A row keeps its phone, e-mail, name, place, form, product, page and campaign, its status and its
 * dates; a row the old staff already turned into a request is linked to that request's lead (the request is imported
 * first). A row the old site would have deleted by now (older than the retention and not a lead) is not imported, and
 * a row still "captured" is kept as it is: the ERP moves it to "needs follow-up" when its quarter of an hour is over.
 */
class FormCaptureImporter extends Importer
{
    /** Old status => the ERP's. */
    private const STATUSES = [
        'CAPTURED' => WebsiteFormCapture::STATUS_CAPTURED,
        'ABANDONED' => WebsiteFormCapture::STATUS_ABANDONED,
        'CONTACTED' => WebsiteFormCapture::STATUS_CONTACTED,
        'CONVERTED' => WebsiteFormCapture::STATUS_CONVERTED,
        'DISMISSED' => WebsiteFormCapture::STATUS_DISMISSED,
        'SPAM' => WebsiteFormCapture::STATUS_SPAM,
    ];

    public function entity(): string
    {
        return 'form_capture';
    }

    public function run(ImportContext $context): void
    {
        $products = collect($context->export->rows('Product'))->keyBy(fn (array $row): string => (string) ($row['id'] ?? ''));
        $old = 0;

        foreach ($context->export->rows('FormLead') as $row) {
            $id = (string) ($row['id'] ?? '');
            $key = $this->text($row['captureKey'] ?? null, 64);
            $form = $this->text($row['formId'] ?? null, 40);

            if ($id === '' || $key === null || $form === null) {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $status = self::STATUSES[strtoupper(trim((string) ($row['status'] ?? 'CAPTURED')))] ?? WebsiteFormCapture::STATUS_CAPTURED;
            $createdAt = $this->dateOf($row['createdAt'] ?? null) ?? now();

            // The old site deleted these after 90 days; the ERP does too, so there is no point in bringing them in.
            if ($status !== WebsiteFormCapture::STATUS_CONVERTED && $createdAt->lt(now()->subDays(90))) {
                $old++;
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            if (WebsiteFormCapture::query()->where('capture_key', $key)->where('form_id', $form)->exists()) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $this->create($context, $id, function () use ($context, $row, $key, $form, $status, $createdAt, $products): WebsiteFormCapture {
                $lead = filled($row['quoteId'] ?? null) ? $context->known('quote_request', (string) $row['quoteId']) : null;
                $product = filled($row['productId'] ?? null) ? $products->get((string) $row['productId']) : null;
                $productRecord = $product !== null && filled($row['productId'] ?? null) ? $context->known('product', (string) $row['productId']) : null;
                $phone = $this->text($row['phone'] ?? null, 40);

                $capture = new WebsiteFormCapture([
                    'capture_key' => $key,
                    'form_id' => Str::limit($form, 40, ''),
                    'phone' => $phone !== null ? Str::limit(Phone::normalize($phone), 40, '') : null,
                    'email' => $this->text($row['email'] ?? null, 190),
                    'name' => $this->text($row['name'] ?? null, 120),
                    'location' => $this->text($row['location'] ?? null, 150),
                    'product_id' => $productRecord !== null && Product::query()->withTrashed()->whereKey($productRecord->record_id)->exists() ? $productRecord->record_id : null,
                    'product_name' => $this->text($row['productName'] ?? null, 150),
                    'page_path' => $this->text($row['pagePath'] ?? null, 190),
                    'locale' => $this->text($row['locale'] ?? null, 5),
                    'utm_source' => $this->text($row['utmSource'] ?? null, 120),
                    'utm_medium' => $this->text($row['utmMedium'] ?? null, 120),
                    'utm_campaign' => $this->text($row['utmCampaign'] ?? null, 120),
                    'ip_hash' => $this->text($row['ipHash'] ?? null, 32),
                    'user_agent' => $this->text($row['userAgent'] ?? null, 190),
                    'status' => $status,
                    'known_customer' => ($row['knownCustomer'] ?? false) === true,
                    'lead_id' => $lead !== null && Lead::query()->withTrashed()->whereKey($lead->record_id)->exists() ? $lead->record_id : null,
                    'notified_at' => $this->dateOf($row['notifiedAt'] ?? null),
                    'contacted_by' => $this->text($row['contactedBy'] ?? null, 191),
                    'note' => $this->text($row['note'] ?? null),
                ]);
                $capture->created_at = $createdAt;
                $capture->updated_at = $this->dateOf($row['updatedAt'] ?? null) ?? $createdAt;
                $capture->save();

                return $capture;
            });
        }

        if ($old > 0) {
            $context->report->note($this->entity(), __(':count unfinished forms older than 90 days that never became a request were not imported: the old site deletes them after 90 days too.', ['count' => $old]));
        }
    }
}
