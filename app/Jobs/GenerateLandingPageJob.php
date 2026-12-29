<?php

namespace App\Jobs;

use App\Filament\Resources\Offers\OfferResource;
use App\Jobs\Concerns\KeepsRequesterLocale;
use App\Models\Offer;
use App\Models\User;
use App\Scopes\CompanyScope;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\OfferLandingPageAiGenerator;
use App\Support\SecretScrubber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Writes an offer's landing page with AI off the web request (one call can take over a minute) and tells the person
 * who asked. The page sections are saved on the offer; nothing is published by this.
 */
class GenerateLandingPageJob implements ShouldQueue
{
    use KeepsRequesterLocale;
    use Queueable;

    public int $tries = 1;

    /** The one AI call is given 100 seconds. */
    public int $timeout = 180;

    public function __construct(public int $offerId, public ?int $userId = null)
    {
        $this->rememberLocale();
    }

    /** Set while a page is being written, so a second click does not pay for a second one. */
    public static function runningKey(int $offerId): string
    {
        return "ai-landing-page-writing:{$offerId}";
    }

    /** Queues the writing, or says false when this offer's page is already being written. */
    public static function start(Offer $offer, ?int $userId): bool
    {
        if (! Cache::add(self::runningKey((int) $offer->getKey()), true, now()->addMinutes(10))) {
            return false;
        }

        static::dispatch((int) $offer->getKey(), $userId);

        return true;
    }

    public function handle(CompanyContext $context, OfferLandingPageAiGenerator $generator): void
    {
        $this->inRequesterLocale(function () use ($context, $generator): void {
            $offer = $this->offer();

            if ($offer === null) {
                return;
            }

            $context->within($offer->company, function () use ($offer, $generator): void {
                try {
                    Context::scope(fn () => $generator->generate($offer), ['ai_user_id' => $this->userId]);
                    $this->tell($offer, __('Landing page ready'), __('The AI wrote the landing page of ":title". Open it to read and edit it.', ['title' => $offer->title]));
                } catch (Throwable $exception) {
                    $this->tell($offer, __('Could not generate the landing page'), $this->reason($exception));
                }
            });
        });

        Cache::forget(self::runningKey($this->offerId));
    }

    /** A worker stopped for running too long still says so. */
    public function failed(?Throwable $exception): void
    {
        Cache::forget(self::runningKey($this->offerId));

        $this->inRequesterLocale(function (): void {
            if (($offer = $this->offer()) !== null) {
                $this->tell($offer, __('Could not generate the landing page'), __('It took too long and was stopped. Please try again.'));
            }
        });
    }

    private function offer(): ?Offer
    {
        $offer = Offer::query()->withoutGlobalScope(CompanyScope::class)->with('company')->find($this->offerId);

        return $offer?->company === null ? null : $offer;
    }

    /** The reason in words; anything unexpected is also reported to the super admins. */
    private function reason(Throwable $exception): string
    {
        if ($exception instanceof RuntimeException) {
            return $exception->getMessage();
        }

        report($exception);

        return Str::limit(SecretScrubber::scrub($exception->getMessage()), 200);
    }

    private function tell(Offer $offer, string $title, string $body): void
    {
        $user = $this->userId === null ? null : User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        app(BusinessNotificationService::class)->notifyUser(
            $user,
            'ai-landing-page',
            $title,
            $body,
            ['offer_id' => (string) $offer->getKey(), 'company_id' => (string) $offer->company_id],
            rescue(fn (): string => OfferResource::getUrl('edit', ['record' => $offer], panel: 'admin'), rescue: null, report: false),
            __('Open offer'),
        );
    }
}
