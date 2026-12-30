<?php

namespace App\Console\Commands;

use App\Jobs\RunWeeklyAdReviewJob;
use App\Models\MetaAdAccount;
use App\Scopes\CompanyScope;
use Illuminate\Console\Command;

class SendWeeklyAdReviews extends Command
{
    protected $signature = 'ads:weekly-review';

    protected $description = 'Queue the weekly AI look at each Meta ad account that switched it on (drafts only, nothing is launched)';

    public function handle(): int
    {
        $accounts = MetaAdAccount::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('is_active', true)
            ->where('ai_weekly_review', true)
            ->whereHas('company', fn ($query) => $query->where('is_active', true))
            ->pluck('id');

        foreach ($accounts as $id) {
            RunWeeklyAdReviewJob::dispatch((int) $id);
        }

        $this->info("Queued {$accounts->count()} weekly ad review(s).");

        return self::SUCCESS;
    }
}
