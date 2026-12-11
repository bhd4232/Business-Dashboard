<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemExportFile;
use App\Services\TasneemImport\TasneemImportService;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * php artisan tasneem:import /path/to/erp-export --company=tasneem-knit            (a dry run: nothing is written)
 * php artisan tasneem:import /path/to/erp-export --company=tasneem-knit --apply --confirm=tasneem-import-review.json
 *
 * Brings the data the Tasneem Knit website's scripts/export-for-erp.ts wrote into one company (website-admin move,
 * step 2b; runbook docs/tasneem-import.md). Without --apply nothing is written: the same checks run and are rolled
 * back, and a review file lists every row that waits for the owner's yes (built-in sample content, closed quote
 * requests). Customer accounts move only with --with-accounts.
 */
class ImportTasneem extends Command
{
    protected $signature = 'tasneem:import
        {path : The folder script export-for-erp.ts wrote, or the tasneem-export.json inside it}
        {--company= : The id or slug of the company that receives the data}
        {--apply : Write to the database. Without it nothing is written (a dry run)}
        {--confirm= : A review file in which you set "confirm": true on the rows you accept}
        {--review= : Where to write the review file (default: next to the export)}
        {--only=* : Run only these parts, for example --only=blog --only=project}
        {--with-accounts : Also move the customer accounts (the export must have been made with --with-accounts)}';

    protected $description = 'Import the Tasneem Knit website export into one company (dry run unless --apply is given)';

    public function handle(TasneemImportService $imports): int
    {
        $company = $this->company();

        if ($company === null) {
            $this->error(__('Choose the company with --company=<id or slug>.'));

            return self::FAILURE;
        }

        try {
            $export = TasneemExportFile::open((string) $this->argument('path'));
            $confirmations = $this->confirmations();
            $apply = (bool) $this->option('apply');
            $report = $imports->run($company, $export, ! $apply, $confirmations, (array) $this->option('only'), (bool) $this->option('with-accounts'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->show($report, $apply, $company);
        $this->writeReview($report, $confirmations, (string) $this->argument('path'));

        return $report->hasFailures() ? self::FAILURE : self::SUCCESS;
    }

    protected function company(): ?Company
    {
        $key = trim((string) $this->option('company'));

        if ($key === '') {
            return null;
        }

        return Company::query()->where('slug', $key)->orWhere('id', ctype_digit($key) ? (int) $key : 0)->first();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function confirmations(): array
    {
        $path = trim((string) $this->option('confirm'));

        if ($path === '') {
            return [];
        }

        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($data)) {
            throw new InvalidArgumentException(__('The confirmation file :path cannot be read.', ['path' => $path]));
        }

        return $data;
    }

    protected function show(ImportReport $report, bool $apply, Company $company): void
    {
        $this->line($apply
            ? __('IMPORT into :company', ['company' => $company->name])
            : __('DRY RUN for :company: nothing was written.', ['company' => $company->name]));

        $rows = [];

        foreach ($report->counts() as $entity => $outcomes) {
            $rows[] = [
                $entity,
                $outcomes[ImportReport::CREATED] ?? 0,
                $outcomes[ImportReport::EXISTING] ?? 0,
                $outcomes[ImportReport::UNCONFIRMED] ?? 0,
                $outcomes[ImportReport::SKIPPED] ?? 0,
                $outcomes[ImportReport::FAILED] ?? 0,
            ];
        }

        $this->table(
            [__('Part'), $apply ? __('Created') : __('Would be created'), __('Already here'), __('Waiting for your confirmation'), __('Skipped'), __('Failed')],
            $rows,
        );

        $this->line($apply
            ? __(':count files copied.', ['count' => $report->filesCopied()])
            : __(':count files would be copied.', ['count' => $report->filesCopied()]));

        foreach ($report->notes() as $entity => $notes) {
            $this->newLine();
            $this->warn($entity.':');

            foreach ($notes as $note) {
                $this->line('  - '.$note);
            }
        }
    }

    /**
     * Writes the review file: every row waiting for a yes, with "confirm": false (true for the rows already
     * confirmed in the file that was given), so the owner edits it and runs again with --confirm.
     *
     * @param  array<string, array<string, mixed>>  $confirmations
     */
    protected function writeReview(ImportReport $report, array $confirmations, string $exportPath): void
    {
        if ($report->reviewRows() === []) {
            return;
        }

        $path = trim((string) $this->option('review'));

        if ($path === '') {
            $path = (is_dir($exportPath) ? rtrim($exportPath, '/\\') : dirname($exportPath)).DIRECTORY_SEPARATOR.'tasneem-import-review.json';
        }

        file_put_contents($path, json_encode($report->reviewRows(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->newLine();
        $this->line(__('The rows waiting for your yes are listed in :path. Set "confirm": true on the ones to import, then run again with --apply --confirm=:path.', ['path' => $path]));
    }
}
