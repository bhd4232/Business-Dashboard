<?php

namespace App\Jobs;

use App\Filament\Pages\MetaAdsAiAssistant;
use App\Jobs\Concerns\KeepsRequesterLocale;
use App\Models\MetaAdAccount;
use App\Models\User;
use App\Scopes\CompanyScope;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\MetaAdsAiAssistantService;
use App\Support\BanglaDigits;
use App\Support\SecretScrubber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The AI Marketing Assistant's recommendation run, off the web request (several AI calls). It only writes draft
 * proposals — nothing is launched or spent — and tells the person who asked.
 */
class GenerateAdRecommendationsJob implements ShouldQueue
{
    use KeepsRequesterLocale;
    use Queueable;

    public int $tries = 1;

    /** Up to four AI calls of 60 seconds each. */
    public int $timeout = 300;

    public function __construct(public int $accountId, public ?int $userId = null)
    {
        $this->rememberLocale();
    }

    /** Set while a run is going, so a second click does not pay for a second one. */
    public static function runningKey(int $accountId): string
    {
        return "ai-ad-recommendations:{$accountId}";
    }

    /** Queues a run, or says false when one is already going for this ad account. */
    public static function start(MetaAdAccount $account, ?int $userId): bool
    {
        if (! Cache::add(self::runningKey((int) $account->getKey()), true, now()->addMinutes(10))) {
            return false;
        }

        static::dispatch((int) $account->getKey(), $userId);

        return true;
    }

    public static function running(int $accountId): bool
    {
        return Cache::has(self::runningKey($accountId));
    }

    public function handle(CompanyContext $context, MetaAdsAiAssistantService $service): void
    {
        $this->inRequesterLocale(function () use ($context, $service): void {
            $account = $this->account();

            if ($account === null) {
                return;
            }

            $context->within($account->company, function () use ($account, $service): void {
                try {
                    $proposals = Context::scope(fn () => $service->generateRecommendations($account), ['ai_user_id' => $this->userId]);
                    $this->tell($account, __('Recommendations ready'), BanglaDigits::localize(__(':count draft proposals — review before launching any of them.', ['count' => $proposals->count()])));
                } catch (Throwable $exception) {
                    $this->tell($account, __('Could not generate recommendations'), $this->reason($exception));
                }
            });
        });

        Cache::forget(self::runningKey($this->accountId));
    }

    /** A worker stopped for running too long still says so. */
    public function failed(?Throwable $exception): void
    {
        Cache::forget(self::runningKey($this->accountId));

        $this->inRequesterLocale(function (): void {
            if (($account = $this->account()) !== null) {
                $this->tell($account, __('Could not generate recommendations'), __('It took too long and was stopped. Please try again.'));
            }
        });
    }

    private function account(): ?MetaAdAccount
    {
        $account = MetaAdAccount::query()->withoutGlobalScope(CompanyScope::class)->with('company')->find($this->accountId);

        return $account?->company === null ? null : $account;
    }

    /** The reason in words; anything unexpected is also reported to the super admins. */
    private function reason(Throwable $exception): string
    {
        if ($exception instanceof ValidationException) {
            return implode(' ', collect($exception->errors())->flatten()->all());
        }

        if ($exception instanceof RuntimeException) {
            return $exception->getMessage();
        }

        report($exception);

        return Str::limit(SecretScrubber::scrub($exception->getMessage()), 200);
    }

    private function tell(MetaAdAccount $account, string $title, string $body): void
    {
        $user = $this->userId === null ? null : User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        app(BusinessNotificationService::class)->notifyUser(
            $user,
            'ai-ad-recommendations',
            $title,
            $body,
            ['meta_ad_account_id' => (string) $account->getKey(), 'company_id' => (string) $account->company_id],
            rescue(fn (): string => MetaAdsAiAssistant::getUrl(['accountId' => $account->getKey()], panel: 'admin'), rescue: null, report: false),
            __('Open AI Assistant'),
        );
    }
}
