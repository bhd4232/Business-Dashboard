<?php

namespace App\Services\NoorImport;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\NoorImport\Importers\AccountImporter;
use App\Services\NoorImport\Importers\BlogCommentImporter;
use App\Services\NoorImport\Importers\BlogImporter;
use App\Services\NoorImport\Importers\BlogSubscriberImporter;
use App\Services\NoorImport\Importers\CategoryImporter;
use App\Services\NoorImport\Importers\CertificationImporter;
use App\Services\NoorImport\Importers\ContactLogImporter;
use App\Services\NoorImport\Importers\EmailThreadImporter;
use App\Services\NoorImport\Importers\FaqImporter;
use App\Services\NoorImport\Importers\FormLeadImporter;
use App\Services\NoorImport\Importers\PartnerImporter;
use App\Services\NoorImport\Importers\ProductImporter;
use App\Services\NoorImport\Importers\ProductReviewImporter;
use App\Services\NoorImport\Importers\ProjectImporter;
use App\Services\NoorImport\Importers\QuoteRequestImporter;
use App\Services\NoorImport\Importers\SiteSettingImporter;
use App\Services\NoorImport\Importers\StaffSheetImporter;
use App\Services\NoorImport\Importers\StatImporter;
use App\Services\NoorImport\Importers\StockMovementImporter;
use App\Services\NoorImport\Importers\TestimonialImporter;
use App\Services\WebsiteWebhookDispatcher;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Brings what scripts/export-for-erp.ts exported from the Noor Solar website into one company of the ERP (Noor Solar
 * move, step 6).
 *
 * A dry run does exactly what a real run does (the same code, the same checks, so a clash is found now and not
 * later) inside a database transaction that is rolled back at the end; no file is written and the website is not told
 * anything. A real run commits, and tells the website once at the end. Either way the importers skip what an earlier
 * run brought in (the `import_records` table), so running it again never makes a copy.
 */
class NoorImportService
{
    /** @var list<class-string<Importer>> in the order they run */
    public const IMPORTERS = [
        CategoryImporter::class,
        ProductImporter::class,
        ProductReviewImporter::class,
        TestimonialImporter::class,
        FaqImporter::class,
        StatImporter::class,
        CertificationImporter::class,
        PartnerImporter::class,
        ProjectImporter::class,
        BlogImporter::class,
        AccountImporter::class,
        QuoteRequestImporter::class,
        SiteSettingImporter::class,
        // Step 1b: the staff app's pieces (after the requests, products and posts they point to).
        FormLeadImporter::class,
        ContactLogImporter::class,
        BlogCommentImporter::class,
        BlogSubscriberImporter::class,
        StockMovementImporter::class,
        StaffSheetImporter::class,
        EmailThreadImporter::class,
    ];

    public function __construct(
        protected CompanyContext $context,
        protected CompanyStorageService $storage,
    ) {}

    /** @return list<Importer> */
    public function importers(): array
    {
        return array_map(fn (string $class): Importer => app($class), self::IMPORTERS);
    }

    /** The keys --only accepts. @return list<string> */
    public function entities(): array
    {
        return array_map(fn (Importer $importer): string => $importer->entity(), $this->importers());
    }

    /**
     * @param  array<string, array<string, mixed>>  $confirmations  entity => source id => true
     * @param  list<string>  $only  run only these parts (empty = all)
     * @param  array<string, mixed>  $options  run options, for example `mailbox` for the e-mails
     */
    public function run(Company $company, ExportFile $export, bool $dryRun, array $confirmations = [], array $only = [], array $options = []): ImportReport
    {
        $unknown = array_diff($only, $this->entities());

        if ($unknown !== []) {
            throw new InvalidArgumentException(__('Unknown part: :parts. Choose from: :known.', ['parts' => implode(', ', $unknown), 'known' => implode(', ', $this->entities())]));
        }

        $report = new ImportReport;
        $website = app(WebsiteWebhookDispatcher::class);
        app()->instance(WebsiteWebhookDispatcher::class, new NullWebsiteWebhookDispatcher);

        try {
            $this->context->within($company, function () use ($company, $export, $dryRun, $confirmations, $only, $options, $report): void {
                $context = new ImportContext($company, $export, $report, $dryRun, $confirmations, $this->storage, ImportContext::SOURCE, $options);

                DB::beginTransaction();

                try {
                    foreach ($this->importers() as $importer) {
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
