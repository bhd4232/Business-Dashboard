<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\EmailMessage;
use App\Services\CompanyContext;
use App\Services\Email\Inbox\EmailAutoReplier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * The AI's turn on one received email (Email inbox Phase 2 step 13), after the mailbox's waiting time. Runs inside the
 * message's company and puts the previous one back, as every queued job must. Not retried: a mail is not safe to send twice.
 */
class AutoReplyEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $messageId) {}

    public function handle(EmailAutoReplier $replier, CompanyContext $context): void
    {
        $companyId = EmailMessage::withoutGlobalScopes()->whereKey($this->messageId)->value('company_id');
        $company = $companyId ? Company::query()->find($companyId) : null;

        if ($company === null) {
            return;
        }

        $context->within($company, function () use ($replier): void {
            $message = EmailMessage::query()->find($this->messageId);

            if ($message !== null) {
                $replier->handle($message);
            }
        });
    }
}
