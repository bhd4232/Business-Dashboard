<?php

namespace App\Services\TasneemImport;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\NullWebsiteWebhookDispatcher;
use App\Services\TasneemImport\Importers\AccountImporter;
use App\Services\TasneemImport\Importers\AffiliateImporter;
use App\Services\TasneemImport\Importers\BlogImporter;
use App\Services\TasneemImport\Importers\CaseStudyImporter;
use App\Services\TasneemImport\Importers\CategoryImporter;
use App\Services\TasneemImport\Importers\CompanyImporter;
use App\Services\TasneemImport\Importers\FaqImporter;
use App\Services\TasneemImport\Importers\PortalImporter;
use App\Services\TasneemImport\Importers\ProductImporter;
use App\Services\TasneemImport\Importers\ProjectImporter;
use App\Services\TasneemImport\Importers\QuoteImporter;
use App\Services\TasneemImport\Importers\RedirectImporter;
use App\Services\TasneemImport\Importers\TeamImporter;
use App\Services\TasneemImport\Importers\TestimonialImporter;
use App\Services\WebsiteWebhookDispatcher;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Brings what the Tasneem Knit website's scripts/export-for-erp.ts exported into one company (website-admin move,
 * step 2b; docs/tasneem-import.md), the same way the Noor Solar import does: a dry run runs the very same code inside a
 * transaction that is rolled back (no file written, the website told nothing); a real run commits and tells the
 * website once at the end. Rows brought in are remembered in `import_records` under the source "tasneem-knit", so a
 * repeat run never makes a copy.
 */
class TasneemImportService
{
    public const SOURCE = 'tasneem-knit';

    /** @var list<class-string<TasneemImporter>> in the order they run */
    public const IMPORTERS = [
        CategoryImporter::class,
        ProductImporter::class,
        BlogImporter::class,
        ProjectImporter::class,
        TestimonialImporter::class,
        CaseStudyImporter::class,
        TeamImporter::class,
        FaqImporter::class,
        RedirectImporter::class,
        PortalImporter::class,
        CompanyImporter::class,
        QuoteImporter::class,
        AccountImporter::class,
        AffiliateImporter::class,
    ];

    public function __construct(
        protected CompanyContext $context,
        protected CompanyStorageService $storage,
    ) {}

    /** @return list<TasneemImporter> */
    public function importers(): array
    {
        return array_map(fn (string $class): TasneemImporter => app($class), self::IMPORTERS);
    }

    /** The keys --only accepts. @return list<string> */
    public function entities(): array
    {
        return array_map(fn (TasneemImporter $importer): string => $importer->entity(), $this->importers());
    }

    /**
     * @param  array<string, array<string, mixed>>  $confirmations  entity => source id => true / {confirm: true, …}
     * @param  list<string>  $only  run only these parts (empty = all)
     * @param  bool  $withAccounts  move the customer accounts too (the command's --with-accounts)
     */
    public function run(Company $company, TasneemExportFile $export, bool $dryRun, array $confirmations = [], array $only = [], bool $withAccounts = false): ImportReport
    {
        $unknown = array_diff($only, $this->entities());

        if ($unknown !== []) {
            throw new InvalidArgumentException(__('Unknown part: :parts. Choose from: :known.', ['parts' => implode(', ', $unknown), 'known' => implode(', ', $this->entities())]));
        }

        $report = new ImportReport;
        $website = app(WebsiteWebhookDispatcher::class);
        app()->instance(WebsiteWebhookDispatcher::class, new NullWebsiteWebhookDispatcher);

        try {
            $this->context->within($company, function () use ($company, $export, $dryRun, $confirmations, $only, $withAccounts, $report): void {
                $context = new ImportContext($company, $export, $report, $dryRun, $confirmations, $this->storage, self::SOURCE);

                DB::beginTransaction();

                try {
                    foreach ($this->importers() as $importer) {
                        if ($importer instanceof AccountImporter) {
                            $importer->enabled = $withAccounts;
                        }

                        if ($only === [] || in_array($importer->entity(), $only, true)) {
                            $importer->run($context);
                        }
                    }

                    $dryRun ? DB::rollBack() : DB::commit();
                } catch (Throwable $exception) {
                    DB::rollBack();

                    throw $exception;
                }
            });
        } finally {
            app()->instance(WebsiteWebhookDispatcher::class, $website);
        }

        if (! $dryRun && $this->created($report) > 0) {
            $website->dispatchStorefrontUpdated($company->getKey());
        }

        return $report;
    }

    protected function created(ImportReport $report): int
    {
        return array_sum(array_map(fn (string $entity): int => $report->total($entity, ImportReport::CREATED), array_keys($report->counts())));
    }
}
