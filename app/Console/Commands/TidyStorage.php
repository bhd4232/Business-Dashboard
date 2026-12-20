<?php

namespace App\Console\Commands;

use App\Services\DeploymentErrorReporter;
use App\Services\StorageTidy;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
use RuntimeException;

class TidyStorage extends Command
{
    protected $signature = 'storage:tidy {--dry-run : Only count what would be removed}';

    protected $description = 'Remove expired cache entries, compiled views, leftover uploads, old sessions and old logs so the disk does not fill up';

    public function handle(StorageTidy $tidy, DeploymentErrorReporter $reporter): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $results = $tidy->run($dryRun);
        $failed = [];

        $this->table(
            ['Area', $dryRun ? 'Would remove' : 'Removed', 'Size', 'Note'],
            collect($results)->map(fn (array $result, string $area): array => [
                $area,
                $result['files'],
                Number::fileSize($result['bytes'], precision: 1),
                $result['error'] ?? ($result['note'] ?? ''),
            ])->values()->all(),
        );

        foreach ($results as $area => $result) {
            if (isset($result['error'])) {
                $failed[] = "{$area}: {$result['error']}";
            }
        }

        if ($failed !== []) {
            $this->error('Could not tidy: '.implode('; ', $failed));
            rescue(fn () => $reporter->report('storage:tidy', new RuntimeException('Storage clean-up could not tidy '.implode('; ', $failed)), ['areas' => array_keys($results)]), report: false);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
