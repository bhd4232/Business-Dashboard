<?php

namespace App\Jobs;

use App\Filament\Pages\MetaAdsAiAssistant;
use App\Models\MetaAdAccount;
use App\Scopes\CompanyScope;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\MetaAdsAiAssistantService;
use App\Services\MetaMarketingApiClient;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The weekly look at one ad account (switched on per account): the last 7 days' results from Meta, and new draft
 * ideas from the AI Assistant. It reads and writes drafts only — nothing is launched, changed or spent on Meta.
 */
class RunWeeklyAdReviewJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** One Meta read and up to four AI calls. */
    public int $timeout = 360;

    public function __construct(public int $accountId) {}

    public function handle(CompanyContext $context, MetaMarketingApiClient $meta, MetaAdsAiAssistantService $assistant, BusinessNotificationService $notifications): void
    {
        $account = MetaAdAccount::query()->withoutGlobalScope(CompanyScope::class)->with('company')->find($this->accountId);

        if ($account?->company === null) {
            return;
        }

        // Never at the same time as a run someone started by hand.
        if (! Cache::add(GenerateAdRecommendationsJob::runningKey($this->accountId), true, now()->addMinutes(10))) {
            return;
        }

        try {
            $context->within($account->company, function () use ($account, $meta, $assistant, $notifications): void {
                $lines = [$this->lastWeek($account, $meta), $this->ideas($account, $assistant)];

                $notifications->notifyCompany(
                    $account->company,
                    'ai-weekly-ads',
                    'marketing.create',
                    __('Weekly ad review: :account', ['account' => $account->name]),
                    implode(' ', array_filter($lines)),
                    ['meta_ad_account_id' => (string) $account->getKey()],
                    rescue(fn (): string => MetaAdsAiAssistant::getUrl(['accountId' => $account->getKey()], panel: 'admin'), rescue: null, report: false),
                    __('Open AI Assistant'),
                );
            });
        } finally {
            Cache::forget(GenerateAdRecommendationsJob::runningKey($this->accountId));
        }
    }

    /** What the account spent and got in the last 7 days, read from Meta without changing the synced figures. */
    private function lastWeek(MetaAdAccount $account, MetaMarketingApiClient $meta): string
    {
        try {
            $campaigns = $meta->campaigns($account, 'last_7d');
        } catch (ValidationException) {
            // No token or account ID saved: a setup gap, not an error to report.
            return __('Meta did not give last week\'s figures.');
        } catch (Throwable $exception) {
            report($exception);

            return __('Meta did not give last week\'s figures.');
        }

        $spend = 0.0;
        $clicks = 0;
        $purchases = 0;

        foreach ($campaigns as $campaign) {
            $row = data_get($campaign, 'insights.data.0', []);
            $spend += (float) data_get($row, 'spend', 0);
            $clicks += (int) data_get($row, 'clicks', 0);
            $actions = collect(data_get($row, 'actions', []))->keyBy('action_type');
            // Meta's combined purchase count, else the website's own.
            $purchases += (int) data_get($actions->get('omni_purchase') ?? $actions->get('purchase'), 'value', 0);
        }

        return BanglaDigits::localize(__('Last 7 days: spent :spend, :clicks clicks, :purchases purchases.', [
            'spend' => ($account->currency ?: '').' '.MoneyFormatter::screenNumber($spend),
            'clicks' => (string) $clicks,
            'purchases' => (string) $purchases,
        ]));
    }

    private function ideas(MetaAdAccount $account, MetaAdsAiAssistantService $assistant): string
    {
        if (($problem = $assistant->problem($account)) !== null) {
            return __('No new ideas: :reason', ['reason' => $problem]);
        }

        try {
            $count = $assistant->generateRecommendations($account)->count();
        } catch (ValidationException $exception) {
            return __('No new ideas: :reason', ['reason' => implode(' ', collect($exception->errors())->flatten()->all())]);
        } catch (RuntimeException $exception) {
            return __('No new ideas: :reason', ['reason' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return __('No new ideas this week: the AI request failed.');
        }

        return BanglaDigits::localize(__(':count draft ideas are ready to review.', ['count' => (string) $count]));
    }
}
