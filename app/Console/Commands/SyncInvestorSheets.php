<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\InvestorSheetSync;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorSheetSyncService;
use App\Support\ModuleGuard;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reads each company's investor Google Sheet and applies it (owner request
 * 2026-12-30). Scheduled every 10 minutes; "Sync now" on the settings page
 * runs the same service at once.
 */
class SyncInvestorSheets extends Command
{
    protected $signature = 'investments:sync-sheets {--company= : Company id (default: every active company with the sync turned on)}';

    protected $description = 'Read the investor Google Sheet of every company that turned it on and bring new and corrected rows into the ERP.';

    public function handle(InvestorSheetSyncService $service, CompanyContext $context): int
    {
        $companies = Company::withoutGlobalScopes()
            ->where('is_active', true)
            ->when($this->option('company'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get();

        foreach ($companies as $company) {
            // One company's failure must not stop the others (and is reported, not swallowed).
            ModuleGuard::run("investor-sheet-sync.company-{$company->getKey()}", function () use ($company, $service, $context): void {
                $context->set($company);

                try {
                    $sync = InvestorSheetSync::query()->where('enabled', true)->first();

                    if (! $sync || ! $sync->isReady()) {
                        return;
                    }

                    try {
                        $summary = $service->run($sync);
                        $this->info("{$company->name}: {$summary['rows']} row(s), {$summary['created']} new, {$summary['updated']} corrected, {$summary['deposits']} deposit(s), {$summary['issues']} need attention.");
                    } catch (Throwable $exception) {
                        // A failed read is also saved on the sync as its last error, shown on the settings page.
                        $this->warn("{$company->name}: {$exception->getMessage()}");
                    }
                } finally {
                    $context->clear();
                }
            });
        }

        return self::SUCCESS;
    }
}
