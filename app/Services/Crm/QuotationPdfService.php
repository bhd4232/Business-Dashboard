<?php

namespace App\Services\Crm;

use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\StorefrontSetting;
use App\Services\CompanySettingsService;
use App\Services\CompanyStorageService;
use App\Services\Email\Inbox\OutboundEmailService;
use App\Support\BanglaPdf;
use Throwable;

/**
 * The quotation as a PDF file (Noor Solar move, step 1b part 2: the website e-mailed its quotation PDF with a reply).
 *
 * Since 2026-12-27 (owner, Quick sale & quotation on the app's Staff portal) it is a branded letterhead: the company's
 * own logo, name, address, phone, e-mail, hotline and website (all from the company's settings, never written in the
 * template), the website's theme colour, the lines with each lithium battery's scanned code, totals, the note and
 * the validity. mPDF draws it in the bundled Anek Bangla font (BanglaPdf), so a Bangla name or address prints
 * correctly; the labels stay English, as a business quotation does.
 */
class QuotationPdfService
{
    /** The lead's newest quotation that can still be sent (draft, sent or accepted), or null. */
    public function latestFor(Lead $lead): ?Quotation
    {
        return Quotation::query()
            ->where('lead_id', $lead->getKey())
            ->whereIn('status', ['draft', 'sent', 'accepted'])
            ->latest('id')
            ->first();
    }

    public function filename(Quotation $quotation): string
    {
        return 'Quotation-'.preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $quotation->quotation_number).'.pdf';
    }

    public function render(Quotation $quotation): string
    {
        $quotation->loadMissing(['items.product', 'items.productVariant', 'company', 'customer', 'lead', 'creator']);
        $locale = app()->getLocale();
        app()->setLocale('en');

        try {
            $html = view('quotations.pdf', [
                'quotation' => $quotation,
                'brand' => $this->brand($quotation->company),
            ])->render();

            return BanglaPdf::render($html, 'Quotation '.$quotation->quotation_number, 'A4', [
                'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 16,
                'margin_footer' => 6,
            ]);
        } finally {
            app()->setLocale($locale);
        }
    }

    /**
     * The company's letterhead: everything from its own settings (Company profile, Invoice settings, the website's
     * theme colour). A part that cannot be read is left out; the PDF is still made.
     *
     * @return array{name: string, logo: ?string, address: string, phone: string, email: string, hotline: string, website: string, whatsapp: string, color: string, foreground: string}
     */
    public function brand(?Company $company): array
    {
        $brand = [
            'name' => (string) ($company?->name ?: config('app.name')),
            'logo' => null, 'address' => '', 'phone' => '', 'email' => '', 'hotline' => '', 'website' => '', 'whatsapp' => '',
            'color' => '#0F2A43', 'foreground' => '#FFFFFF',
        ];

        if ($company === null) {
            return $brand;
        }

        try {
            $settings = app(CompanySettingsService::class);
            $profile = $settings->profile($company);
            $invoice = $settings->invoice($company);

            $brand['address'] = trim((string) ($profile['address'] ?? ''));
            $brand['phone'] = trim((string) ($profile['phone'] ?? ''));
            $brand['email'] = trim((string) ($profile['email'] ?? ''));
            $brand['hotline'] = trim((string) ($invoice['hotline'] ?? ''));
            $brand['whatsapp'] = trim((string) ($invoice['whatsapp'] ?? ''));
            $website = trim((string) ($invoice['website'] ?? '')) ?: trim((string) $company->domain);
            $brand['website'] = (string) preg_replace('~^https?://~i', '', rtrim($website, '/'));
            $brand['logo'] = $this->logoDataUri($company);

            $site = StorefrontSetting::primaryFor((int) $company->getKey());
            if ($site !== null) {
                $brand['color'] = $site->normalizedThemeColor();
                $brand['foreground'] = $site->themeForegroundColor();
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return $brand;
    }

    /** The company's logo (else its dark logo) as a data URI mPDF can draw, or null. */
    protected function logoDataUri(Company $company): ?string
    {
        $storage = app(CompanyStorageService::class);

        foreach ([$company->logo, ((array) $company->settings)['dark_logo'] ?? null] as $path) {
            if (! is_string($path) || $path === '') {
                continue;
            }

            try {
                $bytes = $storage->readPublic($path, $company);
            } catch (Throwable) {
                $bytes = null;
            }

            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/png';

            if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'], true)) {
                if ($mime === 'image/webp' && function_exists('imagecreatefromstring') && ($image = @imagecreatefromstring($bytes))) {
                    // mPDF does not read WebP everywhere: hand it a PNG with the transparency kept.
                    imagesavealpha($image, true);
                    ob_start();
                    imagepng($image);
                    $bytes = (string) ob_get_clean();
                    $mime = 'image/png';
                }

                return 'data:'.$mime.';base64,'.base64_encode($bytes);
            }
        }

        return null;
    }

    /** Puts the lead's newest quotation on the draft as a PDF; null when the lead has none. */
    public function attachLatest(EmailMessage $draft, Lead $lead): ?EmailAttachment
    {
        $quotation = $this->latestFor($lead);

        if ($quotation === null) {
            return null;
        }

        return app(OutboundEmailService::class)->addAttachment($draft, $this->filename($quotation), 'application/pdf', $this->render($quotation));
    }
}
