<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\Crm\FormLeadService;
use Illuminate\Console\Command;

/**
 * Unfinished website forms (Noor Solar move, step 1b), every five minutes, one company at a time: a form untouched for
 * 15 minutes becomes "not sent" and the CRM staff are told (unless the phone / e-mail is already a customer or a lead);
 * rows never converted are removed after 90 days. Idempotent. The same job as the website's `/api/cron/messaging`.
 */
class ProcessFormLeads extends Command
{
    protected $signature = 'crm:process-form-leads';

    protected $description = 'Mark unfinished website forms as not sent after 15 minutes (and tell staff), and remove old ones';

    public function handle(CompanyContext $context, FormLeadService $formLeads): int
    {
        $abandoned = 0;
        $purged = 0;

        foreach (Company::query()->orderBy('id')->get() as $company) {
            $context->within($company, function () use ($company, $formLeads, &$abandoned, &$purged): void {
                $abandoned += $formLeads->processAbandoned($company);
                $purged += $formLeads->purge();
            });
        }

        $this->info("Unfinished forms: {$abandoned} marked not sent, {$purged} removed.");

        return self::SUCCESS;
    }
}
