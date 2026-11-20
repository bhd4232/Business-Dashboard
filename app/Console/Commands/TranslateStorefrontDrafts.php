<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Company;
use App\Models\Offer;
use App\Models\Product;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use App\Services\ContentTranslationService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Fills the Bangla versions of the storefront text that already exists (products, categories, collections, pages,
 * slides and the Next.js site's own text), so the Next.js site can show Bangla before the admin has typed anything.
 *
 * It only fills empty Bangla versions. A Bangla version someone has written is never touched, and the English text is
 * never changed. Run it with --dry-run first. Running it again fills only what is still missing.
 */
class TranslateStorefrontDrafts extends Command
{
    protected $signature = 'storefront:translate-drafts
        {--company= : Only this company id}
        {--dry-run : Count what would be filled; call nothing and write nothing}';

    protected $description = 'Fill the missing Bangla versions of the storefront text from the English text';

    public function handle(CompanyContext $context): int
    {
        $companies = Company::query()
            ->when($this->option('company'), fn (Builder $query, mixed $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get();

        if ($companies->isEmpty()) {
            $this->warn('No company to process.');

            return self::SUCCESS;
        }

        foreach ($companies as $company) {
            $this->info("Company {$company->getKey()} ({$company->name})");

            $context->within($company, fn () => $this->translateCompany($company));
        }

        if ($this->option('dry-run')) {
            $this->comment('Dry run: nothing was called or written.');
        }

        return self::SUCCESS;
    }

    protected function translateCompany(Company $company): void
    {
        $service = ContentTranslationService::forCompany($company->getKey());
        $dryRun = (bool) $this->option('dry-run');

        if (! $service->hasKey()) {
            $this->warn('  No Translation API key in Storefront Settings (Next.js site): English text cannot be translated yet. Bangla text is only copied.');
        }

        $rows = [];

        foreach ([
            'Products' => Product::query(),
            'Categories' => Category::query(),
            'Collections' => Offer::query()->where('type', Offer::TYPE_COLLECTION),
            'Pages' => StorefrontPage::query(),
            'Slides' => StorefrontSlide::query(),
        ] as $label => $query) {
            $rows[] = [$label, ...$this->translateRecords($query, $service, $dryRun, $label)];
        }

        $nextjsSetting = StorefrontSetting::nextjsFor($company->getKey());

        if ($nextjsSetting !== null) {
            $rows[] = ['Next.js site text', ...$this->translateRecord($nextjsSetting, $service, $dryRun, 'Next.js site text')];
        }

        $this->table(['Content', 'Filled', 'Bangla main text (enter the English text)', 'Not translated'], $rows);
    }

    /** @return array{0: int, 1: int, 2: int} */
    protected function translateRecords(Builder $query, ContentTranslationService $service, bool $dryRun, string $label): array
    {
        $totals = [0, 0, 0];

        $query->chunkById(100, function ($records) use ($service, $dryRun, $label, &$totals): void {
            foreach ($records as $record) {
                $recordTotals = $this->translateRecord($record, $service, $dryRun, $label);

                $totals = [$totals[0] + $recordTotals[0], $totals[1] + $recordTotals[1], $totals[2] + $recordTotals[2]];
            }
        });

        return $totals;
    }

    /** @return array{0: int, 1: int, 2: int} */
    protected function translateRecord(Model $record, ContentTranslationService $service, bool $dryRun, string $label): array
    {
        $report = $service->fillMissing($record, $record->translatableFields(), $dryRun);

        if ($report['bangla_main'] !== []) {
            $main = (string) $record->getAttribute($record->translatableFields()[0]);
            $this->line("    {$label} #{$record->getKey()}: \"".str($main)->limit(60)->toString().'" has no English text in the main field');
        }

        return [count($report['filled']), count($report['bangla_main']), count($report['unavailable'])];
    }
}
