<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Services\DeploymentErrorReporter;
use App\Services\DiskSpace;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use RuntimeException;

class CheckDiskSpace extends Command
{
    private const REMEMBERED = 'storage_disk_alerted_at';

    protected $signature = 'storage:check';

    protected $description = 'Tell the Super Admins when the disk is nearly full (exit code 1 when it is)';

    public function handle(DiskSpace $disk, DeploymentErrorReporter $reporter): int
    {
        $snapshot = $disk->snapshot();

        if ($snapshot === null) {
            $this->warn('The server did not report the disk size.');

            return self::SUCCESS;
        }

        $free = Number::fileSize($snapshot['free'], precision: 1);
        $this->line("Free: {$free} of ".Number::fileSize($snapshot['total'], precision: 1)." ({$snapshot['percent_free']}%)");

        if (! $disk->isLow($snapshot)) {
            if (filled(AppSetting::getValue(self::REMEMBERED))) {
                AppSetting::setValue(self::REMEMBERED, '');
            }

            return self::SUCCESS;
        }

        // Remembered in the database (not the cache), once and then every remind_hours.
        $alertedAt = AppSetting::getValue(self::REMEMBERED);
        $remindAfter = (int) config('housekeeping.disk.remind_hours', 12);

        if (blank($alertedAt) || now()->subHours($remindAfter)->gte(Carbon::parse($alertedAt))) {
            AppSetting::setValue(self::REMEMBERED, now()->toDateTimeString());

            $message = __('The disk is nearly full: :free free of :total (:percent%). Largest folders: :folders', [
                'free' => $free,
                'total' => Number::fileSize($snapshot['total'], precision: 1),
                'percent' => $snapshot['percent_free'],
                'folders' => implode(', ', $disk->largestFolders()) ?: '-',
            ]);

            rescue(fn () => $reporter->report('storage:disk-low', new RuntimeException($message), ['free_bytes' => $snapshot['free'], 'percent_free' => $snapshot['percent_free']]), report: false);
        }

        $this->error('The disk is nearly full.');

        return self::FAILURE;
    }
}
