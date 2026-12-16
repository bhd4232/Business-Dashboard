<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\StorefrontPortalRequest;
use App\Services\CompanyContext;
use App\Services\PortalRequestEmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Mails staff about a new guest-post / backlink portal request (PortalRequestEmailService). Runs inside the request's
 * company and restores the previous one, as every queued job must.
 */
class SendPortalRequestEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** An email is not safe to repeat, so a failed one is not retried. */
    public int $tries = 1;

    public function __construct(public int $requestId) {}

    public function handle(PortalRequestEmailService $emails, CompanyContext $context): void
    {
        $companyId = StorefrontPortalRequest::withoutGlobalScopes()->whereKey($this->requestId)->value('company_id');
        $company = $companyId ? Company::query()->find($companyId) : null;

        if ($company === null) {
            return;
        }

        $context->within($company, fn (): bool => $emails->send($this->requestId));
    }
}
