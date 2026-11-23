<?php

namespace App\Jobs;

use App\Models\AndroidRelease;
use App\Services\AndroidReleasePushService;
use App\Services\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends the "new app version" push after a super admin published a build. Global: it works on devices of every company,
 * so the company context is cleared explicitly (CLAUDE.md: queued jobs set or clear it themselves).
 */
class SendAndroidReleasePushJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $releaseId) {}

    public function handle(CompanyContext $context, AndroidReleasePushService $push): void
    {
        $context->clear();

        $release = AndroidRelease::query()->find($this->releaseId);

        if ($release) {
            $push->send($release);
        }
    }
}
