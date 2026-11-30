<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyStorageService;
use App\Services\WooCommerceImageRepairService;
use App\Support\WordPressBackup\WooBackupCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class RepairWooCommerceImages extends Command
{
    protected $signature = 'woocommerce:repair-images
        {company : Company slug to repair}
        {--sql= : The old site\'s database dump from the WordPress backup (.sql or .sql.gz)}
        {--uploads= : The old site\'s wp-content/uploads folder from the same backup}
        {--prefix=wp_ : The old database\'s table prefix}
        {--apply : Put the pictures back (without it nothing is saved: dry run)}
        {--allow-local : Allow --apply to write to the local disk when R2 is not active (those files are lost at the next deploy unless /app/storage is a persistent volume)}
        {--sku=* : Only these product SKUs (repeat the option for several)}
        {--report= : Save the full list as a JSON file}
        {--list-files= : Save the picture files this repair needs (paths inside uploads, one per line), to copy only those from a big backup}';

    protected $description = 'Put back WooCommerce-imported product pictures whose file the server lost, from the old site\'s WordPress backup (database dump + uploads folder). Dry run unless --apply is given.';

    public function handle(WooCommerceImageRepairService $service, CompanyStorageService $storage): int
    {
        $company = Company::query()->where('slug', $this->argument('company'))->first();

        if (! $company) {
            $this->error("Company '{$this->argument('company')}' not found.");

            return self::FAILURE;
        }

        $sql = (string) $this->option('sql');
        $uploads = (string) $this->option('uploads');

        if ($sql === '' || $uploads === '') {
            $this->error('Both --sql (the database dump) and --uploads (the wp-content/uploads folder) are required.');

            return self::FAILURE;
        }

        if (! is_dir($uploads)) {
            $this->error("The uploads folder [{$uploads}] does not exist.");

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $disk = $storage->publicDiskName();

        $this->line("Pictures are written to the [{$disk}] disk.");

        if ($apply && $disk !== 'r2_public' && ! $this->option('allow-local')) {
            $this->error('R2 is not active for public files, so restored pictures would go to the local disk and be lost at the next deploy. Fix Cloud Storage first (or pass --allow-local if /app/storage is a persistent volume).');

            return self::FAILURE;
        }

        try {
            $this->info("Reading the products and pictures of the old site from {$sql} ...");
            $catalog = WooBackupCatalog::fromDump($sql, (string) $this->option('prefix'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(count($catalog->products()).' products found in the backup. Checking which pictures the shop has lost ...');

        $plan = $service->plan($company, $catalog, $uploads, (array) $this->option('sku'));
        $rows = $plan['rows'];
        $stats = $plan['stats'];

        $this->info("Checked {$stats['products']} products and {$stats['pictures']} pictures: {$stats['present']} load fine, {$stats['missing']} are missing, {$stats['restorable']} can be restored from the backup.");

        if ($rows !== []) {
            $this->table(
                ['What', 'Pictures'],
                collect($rows)
                    ->groupBy(fn (array $row): string => $this->reasonLabel($row['action'], $row['reason']))
                    ->map(fn ($group, string $label): array => [$label, $group->count()])
                    ->values()
                    ->all(),
            );

            $this->table(
                ['SKU', 'Where', 'Action', 'Missing file', 'File in the backup'],
                collect($rows)->take(25)->map(fn (array $row): array => [
                    $row['sku'],
                    $row['slot'],
                    $row['action'] === 'restore' ? 'RESTORE' : 'keep',
                    $row['current'],
                    $row['source'] ?? '-',
                ])->all(),
            );

            if (count($rows) > 25) {
                $this->line('Showing 25 of '.count($rows).' pictures. Use --report=file.json for the whole list.');
            }
        }

        if ($this->option('report')) {
            file_put_contents((string) $this->option('report'), json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $this->line("Full list saved to {$this->option('report')}.");
        }

        if ($this->option('list-files')) {
            $files = collect($rows)->pluck('source')->filter()->unique()->sort()->values();
            file_put_contents((string) $this->option('list-files'), $files->implode("\n").($files->isEmpty() ? '' : "\n"));
            $this->line("{$files->count()} picture files are needed from the backup; the list is saved to {$this->option('list-files')}.");
        }

        $toRestore = collect($rows)->where('action', 'restore')->count();

        if (! $apply) {
            $this->info("Dry run: {$toRestore} pictures would be restored. Nothing was saved. Add --apply to put them back.");

            return self::SUCCESS;
        }

        if ($toRestore === 0) {
            $this->info('Nothing to restore.');

            return self::SUCCESS;
        }

        // Keep which path each product pointed at, so a change can be undone by hand.
        $stamp = $company->slug.'-'.now()->format('Ymd-His');
        $backup = "image-repair/{$stamp}.json";
        Storage::disk('local')->put($backup, json_encode(
            collect($rows)->where('action', 'restore')->map(fn (array $row): array => [
                'product_id' => $row['product_id'],
                'sku' => $row['sku'],
                'slot' => $row['slot'],
                'path_before' => $row['current'],
            ])->values()->all(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));

        $result = $service->apply($company, $rows, $uploads);

        Storage::disk('local')->put("image-repair/{$stamp}-result.json", json_encode(
            ['changes' => $result['changes'], 'failed' => $result['failed']],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));

        $failed = count($result['failed']);
        $this->info("Restored {$result['restored']} pictures ({$result['skipped']} skipped because they changed since the check, {$failed} failed). The old paths are in storage/app/private/{$backup}, the new ones in storage/app/private/image-repair/{$stamp}-result.json.");

        foreach (array_slice($result['failed'], 0, 10) as $failure) {
            $this->warn("{$failure['sku']} {$failure['slot']}: {$failure['error']}");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function reasonLabel(string $action, string $reason): string
    {
        if ($action === 'restore') {
            return 'RESTORE: file missing, found in the backup';
        }

        return 'keep: '.match ($reason) {
            'not-from-import' => 'not a picture the import made (uploaded by hand)',
            'no-match' => 'product not found in the backup (SKU/slug)',
            'no-image-in-backup' => 'the backup has no picture for this place',
            'file-not-in-backup' => 'the backup database knows it but the file is not in the uploads folder',
            'gallery-count-differs' => 'gallery size differs from the backup (not guessed)',
            'variant-no-sku' => 'variant has no SKU to match on',
            'variant-no-match' => 'variant SKU not found in the backup',
            'invalid-path' => 'path not readable for this company',
            'unsafe-path' => 'the backup names a path outside the uploads folder (ignored)',
            default => $reason,
        };
    }
}
