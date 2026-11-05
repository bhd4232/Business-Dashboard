<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\EmailImport;
use App\Services\CompanyContext;
use App\Services\Email\Inbox\Imap\ImapMailImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One round of an IMAP mail import (see {@see ImapMailImporter}); it puts itself back on the queue while there is more to read.
 * Runs inside the import's company and restores the previous one, as every queued job must. The queue carries only the import's id,
 * never the mail password.
 */
class ImportImapMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $importId) {}

    public function handle(ImapMailImporter $importer, CompanyContext $context): void
    {
        $companyId = EmailImport::withoutGlobalScopes()->whereKey($this->importId)->value('company_id');
        $company = $companyId ? Company::query()->find($companyId) : null;

        if ($company === null) {
            return;
        }

        $again = $context->within($company, function () use ($importer): bool {
            $import = EmailImport::query()->find($this->importId);

            return $import !== null && $importer->run($import);
        });

        if ($again) {
            self::dispatch($this->importId);
        }
    }
}
