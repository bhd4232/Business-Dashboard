<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Lead;
use App\Services\CompanyContext;
use App\Services\QuoteRequestEmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Mails what a new website quotation request calls for: the buyer's acknowledgment and the staff alert
 * (QuoteRequestEmailService). Runs inside the request's company and restores the previous one, as every queued job
 * must.
 */
class SendQuoteRequestEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** An email is not safe to repeat, so a failed one is not retried. */
    public int $tries = 1;

    public function __construct(public int $leadId) {}

    public function handle(QuoteRequestEmailService $emails, CompanyContext $context): void
    {
        $companyId = Lead::withoutGlobalScopes()->whereKey($this->leadId)->value('company_id');
        $company = $companyId ? Company::query()->find($companyId) : null;

        if ($company === null) {
            return;
        }

        $context->within($company, fn (): array => $emails->send($this->leadId));
    }
}
