<?php

namespace App\Services\Crm;

use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\Lead;
use App\Models\Quotation;
use App\Services\Email\Inbox\OutboundEmailService;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The quotation as a PDF file (Noor Solar move, step 1b part 2: the website e-mailed its quotation PDF with a reply).
 * The ERP had a quotation and its public page, but no file; this draws the same lines as a PDF and puts it on an e-mail
 * draft. dompdf cannot shape Bengali text, so the file is always drawn in English (as the supplier report PDF).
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
            return Pdf::loadView('quotations.pdf', ['quotation' => $quotation])->setPaper('a4')->output();
        } finally {
            app()->setLocale($locale);
        }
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
