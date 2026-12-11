<?php

namespace App\Services;

use App\Filament\Resources\StorefrontPortalRequests\StorefrontPortalRequestResource;
use App\Jobs\SendPortalRequestEmailJob;
use App\Mail\ImsMessage;
use App\Models\EmailLog;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontSetting;
use App\Support\Lang;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Tells staff about a new guest-post / backlink portal request (Tasneem move, step 2a), as the Tasneem Knit website
 * did: one e-mail to the portal's contact e-mail on the Next.js site row. It goes out like the quotation alert, through
 * the company's own e-mail account (QuoteRequestEmailService::settingFor), and every result lands in the Email Log. No
 * contact e-mail = no mail. The request is always saved first; the work runs in SendPortalRequestEmailJob.
 */
class PortalRequestEmailService
{
    public function __construct(
        protected StorefrontNotificationService $notifications,
        protected EmailLogService $logs,
        protected QuoteRequestEmailService $quoteEmails,
    ) {}

    public function dispatchFor(StorefrontPortalRequest $request): void
    {
        $address = $this->addressFor((int) $request->company_id);

        if ($address === null) {
            return;
        }

        SendPortalRequestEmailJob::dispatch((int) $request->getKey())->afterCommit();
    }

    /** Sends the alert of one request; true when it went out. */
    public function send(int $requestId): bool
    {
        $request = StorefrontPortalRequest::query()->withoutGlobalScopes()->withoutTrashed()->with('company')->find($requestId);

        if ($request === null) {
            return false;
        }

        $companyId = (int) $request->company_id;
        $address = $this->addressFor($companyId);

        if ($address === null) {
            return false;
        }

        $setting = $this->quoteEmails->settingFor($companyId);

        if ($setting === null || ! $this->notifications->emailDeliveryAvailable($setting)) {
            $this->logs->skipped($companyId, EmailLog::KIND_PORTAL_ALERT, $address, EmailLogService::REASON_NOT_CONFIGURED);

            return false;
        }

        // A job that runs twice must never mail twice.
        if (! Cache::add('portal-request-alert:'.$request->getKey(), true, now()->addDays(2))) {
            $this->logs->skipped($companyId, EmailLog::KIND_PORTAL_ALERT, $address, EmailLogService::REASON_DUPLICATE);

            return false;
        }

        return $this->notifications->sendMailable($setting, $address, $this->alertMail($request), EmailLog::KIND_PORTAL_ALERT);
    }

    /** The portal's contact e-mail of the company's Next.js site, when it is a usable address. */
    public function addressFor(int $companyId): ?string
    {
        $address = trim((string) StorefrontSetting::nextjsFor($companyId)?->portal_contact_email);

        return filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null;
    }

    protected function alertMail(StorefrontPortalRequest $request): ImsMessage
    {
        $service = Lang::map(StorefrontPortalRequest::SERVICES)[$request->service] ?? $request->service;

        $lines = array_values(array_filter([
            __('Service: :service', ['service' => $service]),
            __('Name: :name', ['name' => $request->name]),
            __('Email: :email', ['email' => $request->email]),
            __('Phone: :phone', ['phone' => $request->phone]),
            __('Website: :url', ['url' => $request->site_url]),
            __('Domain rating: :dr', ['dr' => $request->site_dr === null ? '-' : (string) $request->site_dr]),
            filled($request->niche) ? __('Niche: :niche', ['niche' => $request->niche]) : null,
            filled($request->target_url) ? __('Target link: :url', ['url' => $request->target_url]) : null,
            filled($request->anchor_text) ? __('Anchor text: :text', ['text' => $request->anchor_text]) : null,
            __('Message: :message', ['message' => Str::limit(trim((string) $request->message), 1000)]),
        ]));

        return new ImsMessage(
            (string) $request->company?->name,
            __('New :service request from :name', ['service' => mb_strtolower($service), 'name' => $request->name]),
            $lines,
            StorefrontPortalRequestResource::getUrl('index', panel: 'admin'),
        );
    }
}
