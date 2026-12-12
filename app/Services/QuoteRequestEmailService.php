<?php

namespace App\Services;

use App\Filament\Resources\Leads\LeadResource;
use App\Jobs\SendQuoteRequestEmailJob;
use App\Mail\ImsMessage;
use App\Models\EmailLog;
use App\Models\Lead;
use App\Models\StorefrontSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The two e-mails of a new quotation request from the website (Noor Solar move, step 4d):
 *
 * - the buyer's acknowledgment, with the wording the owner wrote on CRM → Emails → Email Templates → Quotation emails.
 *   Like the order emails it has no built-in wording: until the owner writes it, nothing is mailed to a buyer;
 * - an alert to the staff addresses listed on the Next.js site row (Storefront Settings). No addresses, no alert.
 *
 * Both go out through the email account of the company's own site (Integrations → Email Setup) and every result lands
 * in the Email Log. A buyer without an e-mail address or who asked not to be contacted is skipped, with the reason in
 * the log. The caller never waits for a mail server: the work runs in SendQuoteRequestEmailJob.
 */
class QuoteRequestEmailService
{
    public function __construct(
        protected EmailTemplateService $templates,
        protected StorefrontNotificationService $notifications,
        protected EmailLogService $logs,
    ) {}

    /** Queues the mails of a new website request, but only when there is something to send. */
    public function dispatchFor(Lead $lead): void
    {
        if ($lead->source !== 'website') {
            return;
        }

        $companyId = (int) $lead->company_id;
        $setting = $this->settingFor($companyId);
        $alert = $setting !== null && $setting->quoteAlertAddresses() !== [];

        if (! $alert && ! $this->templates->written($companyId, EmailTemplateService::QUOTE_RECEIVED)) {
            return;
        }

        SendQuoteRequestEmailJob::dispatch((int) $lead->getKey())->afterCommit();
    }

    /**
     * Sends the acknowledgment and the staff alert of one request. Returns what went out, for the tests and the job's
     * log: whether the buyer was mailed and how many staff addresses were.
     *
     * @return array{customer: bool, staff: int}
     */
    public function send(int $leadId): array
    {
        $lead = Lead::query()->withoutGlobalScopes()->withoutTrashed()->with(['items', 'company'])->find($leadId);

        if ($lead === null || $lead->source !== 'website') {
            return ['customer' => false, 'staff' => 0];
        }

        $companyId = (int) $lead->company_id;
        $setting = $this->settingFor($companyId);

        return [
            'customer' => $this->acknowledge($lead, $setting),
            'staff' => $this->alertStaff($lead, $setting),
        ];
    }

    protected function acknowledge(Lead $lead, ?StorefrontSetting $setting): bool
    {
        $companyId = (int) $lead->company_id;
        $row = $this->templates->row($companyId, EmailTemplateService::QUOTE_RECEIVED);

        if ($row === null) {
            return false;
        }

        $email = trim((string) $lead->email);
        $recipient = $email !== '' ? $email : '-';

        if ($email === '') {
            return $this->skip($companyId, EmailLog::KIND_QUOTE_REQUEST, $recipient, EmailLogService::REASON_NO_EMAIL);
        }

        if ($lead->opted_out_at !== null) {
            return $this->skip($companyId, EmailLog::KIND_QUOTE_REQUEST, $recipient, EmailLogService::REASON_OPTED_OUT);
        }

        if ($setting === null || ! $this->notifications->emailDeliveryAvailable($setting)) {
            return $this->skip($companyId, EmailLog::KIND_QUOTE_REQUEST, $recipient, EmailLogService::REASON_NOT_CONFIGURED);
        }

        // A job that runs twice must never mail the buyer twice.
        if (! Cache::add('quote-request-ack:'.$lead->getKey(), true, now()->addDays(2))) {
            return $this->skip($companyId, EmailLog::KIND_QUOTE_REQUEST, $recipient, EmailLogService::REASON_DUPLICATE);
        }

        $message = $this->templates->render($companyId, EmailTemplateService::QUOTE_RECEIVED, $this->values($lead), $row);

        return $message !== null
            && $this->notifications->sendMailable($setting, $email, $this->templates->wrap($companyId, $message), EmailLog::KIND_QUOTE_REQUEST);
    }

    protected function alertStaff(Lead $lead, ?StorefrontSetting $setting): int
    {
        $addresses = $setting?->quoteAlertAddresses() ?? [];

        if ($addresses === []) {
            return 0;
        }

        $companyId = (int) $lead->company_id;

        if (! $this->notifications->emailDeliveryAvailable($setting)) {
            foreach ($addresses as $address) {
                $this->skip($companyId, EmailLog::KIND_QUOTE_ALERT, $address, EmailLogService::REASON_NOT_CONFIGURED);
            }

            return 0;
        }

        if (! Cache::add('quote-request-alert:'.$lead->getKey(), true, now()->addDays(2))) {
            foreach ($addresses as $address) {
                $this->skip($companyId, EmailLog::KIND_QUOTE_ALERT, $address, EmailLogService::REASON_DUPLICATE);
            }

            return 0;
        }

        $sent = 0;

        foreach ($addresses as $address) {
            // One address that fails (the log says why) never stops the others.
            if ($this->notifications->sendMailable($setting, $address, $this->alertMail($lead), EmailLog::KIND_QUOTE_ALERT)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** The alert: who asked, what for, and a link to the request's page for staff. */
    protected function alertMail(Lead $lead): ImsMessage
    {
        $lines = array_filter([
            __('Request: :reference', ['reference' => (string) $lead->reference]),
            __('Name: :name', ['name' => $lead->name]),
            __('Phone: :phone', ['phone' => (string) $lead->phone]),
            filled($lead->email) ? __('Email: :email', ['email' => $lead->email]) : null,
            filled($lead->company_name) ? __('Company: :company', ['company' => $lead->company_name]) : null,
            filled($lead->location) ? __('Location: :location', ['location' => $lead->location]) : null,
            filled($lead->quantity_note) ? __('Quantity: :quantity', ['quantity' => $lead->quantity_note]) : null,
            filled($lead->interest) ? __('Items: :items', ['items' => $lead->interest]) : null,
            filled($lead->note) ? __('Message: :message', ['message' => Str::limit(trim((string) $lead->note), 500)]) : null,
            // The form's other answers (Tasneem move, step 2a), as the website labelled them.
            ...collect($lead->request_details ?? [])
                ->filter(fn ($row): bool => is_array($row) && filled($row['label'] ?? null) && filled($row['value'] ?? null))
                ->map(fn (array $row): string => $row['label'].': '.Str::limit((string) $row['value'], 200))
                ->values()
                ->all(),
        ]);

        return new ImsMessage(
            (string) $lead->company?->name,
            __('New quotation request :reference', ['reference' => (string) $lead->reference]),
            array_values($lines),
            LeadResource::getUrl('view', ['record' => $lead], panel: 'admin'),
        );
    }

    /**
     * What the owner's acknowledgment wording can use.
     *
     * @return array<string, string>
     */
    public function values(Lead $lead): array
    {
        return [
            'name' => $lead->name,
            'reference' => (string) $lead->reference,
            'items' => (string) ($lead->interest ?: ''),
            'company' => (string) $lead->company?->name,
        ];
    }

    /** The site whose email account sends: the Next.js site when it can send, else another site of the company. */
    public function settingFor(int $companyId): ?StorefrontSetting
    {
        $candidates = array_values(array_filter([
            StorefrontSetting::nextjsFor($companyId),
            StorefrontSetting::primaryFor($companyId),
            StorefrontSetting::bladeFor($companyId),
        ]));

        foreach ($candidates as $setting) {
            if ($this->notifications->mailConfigured($setting)) {
                return $setting;
            }
        }

        return $candidates[0] ?? null;
    }

    protected function skip(int $companyId, string $kind, string $recipient, string $reason): bool
    {
        $this->logs->skipped($companyId, $kind, $recipient, $reason);

        return false;
    }
}
