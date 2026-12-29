<?php

namespace App\Jobs;

use App\Filament\Pages\VideoGeneration;
use App\Jobs\Concerns\KeepsRequesterLocale;
use App\Models\GeneratedVideo;
use App\Models\Media;
use App\Services\Ai\AiBudgetExceeded;
use App\Services\Ai\AiUsage;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\VideoGeneration\TransientVideoException;
use App\Services\VideoGeneration\VideoGenerationClient;
use App\Services\VideoGeneration\VideoGenerationException;
use App\Services\VideoGeneration\VideoGenerationRequest;
use App\Services\VideoGeneration\VideoPollResult;
use App\Services\VideoGeneration\VideoProviderResolver;
use App\Services\VideoGeneration\VideoProviderSettingsService;
use App\Services\VideoGeneration\VideoSubmissionResult;
use DateTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs one Video Generation request through its full async submit -> poll
 * lifecycle (12_AI_TOOL_MENU_VIDEO_GENERATION_PLAN.md §9). Unlike
 * GenerateImageJob's single synchronous HTTP call, this job re-queues itself
 * with $this->release() after every submit/poll and is popped again as a
 * fresh instance each time — nothing survives between invocations except
 * what is written to the GeneratedVideo row.
 *
 * retryUntil() is the real governor here, not $tries: Laravel's queue worker
 * ignores $tries/maxTries entirely once retryUntil() is defined. Most
 * invocations are short (one submit or one status check); $timeout leaves room
 * for a provider that renders the clip while the submit request waits. A
 * status check the provider cannot answer right now (TransientVideoException)
 * is tried again until the deadline instead of failing the video.
 *
 * Sets/clears CompanyContext explicitly every invocation (CLAUDE.md rule for
 * queued jobs), exactly like GenerateImageJob — the only difference is this
 * happens N times per logical generation instead of once.
 */
class GenerateVideoJob implements ShouldQueue
{
    use KeepsRequesterLocale;
    use Queueable;

    /** Defensive fallback only — retryUntil() below is what actually governs retries. */
    public int $tries = 200;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public int $generatedVideoId)
    {
        $this->rememberLocale();
    }

    /**
     * Once this elapses, Laravel fails the job via its own expiry check
     * *before* handle() runs again — failed() below is the safety net for
     * that case, since the try/catch inside handle() never gets a chance to
     * run.
     */
    public function retryUntil(): DateTime
    {
        $record = GeneratedVideo::withoutGlobalScopes()->find($this->generatedVideoId);

        return $record?->poll_deadline_at ?? $record?->created_at?->addMinutes(30) ?? now()->addMinutes(30);
    }

    public function handle(
        CompanyContext $context,
        VideoProviderSettingsService $providerSettings,
        VideoProviderResolver $resolver,
        CompanyStorageService $storage,
        BusinessNotificationService $notifications,
    ): void {
        $this->inRequesterLocale(fn () => $this->process($context, $providerSettings, $resolver, $storage, $notifications));
    }

    protected function process(
        CompanyContext $context,
        VideoProviderSettingsService $providerSettings,
        VideoProviderResolver $resolver,
        CompanyStorageService $storage,
        BusinessNotificationService $notifications,
    ): void {
        $record = GeneratedVideo::withoutGlobalScopes()->with(['company', 'user'])->find($this->generatedVideoId);

        if (! $record || ! $record->company) {
            return;
        }

        $context->set($record->company);

        try {
            if ($record->isTerminal()) {
                return;
            }

            $profile = $providerSettings->find($record->company, $record->provider_profile_id);

            if ($profile === null) {
                throw new VideoGenerationException(__('The selected video provider profile no longer exists — reconfigure it on Settings → Integrations → Video Providers.'));
            }

            if (VideoProviderSettingsService::isRetired($profile['api_format'])) {
                throw new VideoGenerationException(VideoProviderSettingsService::retiredMessage($profile['api_format']));
            }

            if (! $providerSettings->isConfigured($profile)) {
                throw new VideoGenerationException(__('The selected video provider profile is missing required configuration.'));
            }

            $operation = $record->operation ?: GeneratedVideo::OPERATION_IMAGE_TO_VIDEO;
            $adapter = $resolver->byFormat($profile['api_format']);

            if (! $adapter->supportsOperation($operation)) {
                throw new VideoGenerationException(__('The ":provider" provider cannot do :operation.', [
                    'provider' => $profile['label'],
                    'operation' => __(GeneratedVideo::OPERATIONS[$operation] ?? $operation),
                ]));
            }

            blank($record->external_job_id)
                ? $this->submit($record, $profile, $adapter, $storage, $notifications)
                : $this->poll($record, $profile, $adapter, $storage, $notifications);
        } catch (TransientVideoException $exception) {
            // The provider already has the video: only asking about it failed.
            filled($record->external_job_id)
                ? $this->retryPoll($record, $exception)
                : $this->fail($record, $exception, $notifications);
        } catch (Throwable $exception) {
            $this->fail($record, $exception, $notifications);
        } finally {
            $context->clear();
        }
    }

    /** Marks the row failed and tells the requester. */
    protected function fail(GeneratedVideo $record, Throwable $exception, BusinessNotificationService $notifications): void
    {
        // A spent budget is the company's own limit, not a fault to report.
        if (! $exception instanceof AiBudgetExceeded) {
            report($exception);
        }

        $record->forceFill([
            'status' => GeneratedVideo::STATUS_FAILED,
            'error_message' => $exception instanceof VideoGenerationException || $exception instanceof AiBudgetExceeded
                ? $exception->getMessage()
                : __('The video could not be generated. Please try again.'),
        ])->save();

        // A failed submit is logged where it happens; this is the provider accepting a video it then did not deliver.
        if (filled($record->external_job_id)) {
            app(AiUsage::class)->record((int) $record->company_id, AiUsage::VIDEO, [
                'user_id' => $record->user_id,
                'provider' => $record->api_format,
                'model' => $record->model,
                'status' => AiUsage::FAILED,
                'error' => $exception->getMessage(),
            ]);
        }

        $this->notify($notifications, $record, success: false);
    }

    /** Ask again later; retryUntil() still ends it, with this problem in the message. */
    protected function retryPoll(GeneratedVideo $record, TransientVideoException $exception): void
    {
        $delay = $this->pollDelay($record);

        $record->forceFill([
            'next_poll_at' => now()->addSeconds($delay),
            'provider_response' => [...(array) $record->provider_response, 'last_error' => $exception->getMessage()],
        ])->save();

        $this->release($delay);
    }

    protected function pollDelay(GeneratedVideo $record): int
    {
        return min(60, 15 * (1 + intdiv((int) $record->poll_attempts, 4)));
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function submit(GeneratedVideo $record, array $profile, VideoGenerationClient $adapter, CompanyStorageService $storage, BusinessNotificationService $notifications): void
    {
        $sourceBytes = $storage->readPublic($record->source_image_path, $record->company);

        if (blank($sourceBytes)) {
            throw new VideoGenerationException(__('The starting image for this video could not be found.'));
        }

        app(AiUsage::class)->ensureAllowed((int) $record->company_id, AiUsage::VIDEO, (string) ($profile['model'] ?? ''), $record->user_id);
        $started = microtime(true);

        try {
            $result = $adapter->submit($this->buildRequest($record, $profile, $sourceBytes));
        } catch (Throwable $exception) {
            $this->logCall($record, $profile, ['status' => AiUsage::FAILED, 'error' => $exception->getMessage(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);

            throw $exception;
        }

        $record->forceFill([
            'status' => GeneratedVideo::STATUS_PROCESSING,
            'external_job_id' => $result->externalJobId,
            'provider_label' => $profile['label'],
            'api_format' => $profile['api_format'],
            'model' => $profile['model'] ?: null,
            'submitted_at' => now(),
            'poll_deadline_at' => now()->addMinutes(30),
            'next_poll_at' => now()->addSeconds(15),
            'provider_response' => $result->meta ?: null,
        ])->save();

        if ($result->inlineVideo !== null) {
            $this->storeInlineVideo($record, $profile, $storage, $result);
            $this->notify($notifications, $record, success: true);

            return;
        }

        $this->release(15);
    }

    /**
     * The provider answered with the finished clip.
     *
     * @param  array<string, mixed>  $profile
     */
    protected function storeInlineVideo(GeneratedVideo $record, array $profile, CompanyStorageService $storage, VideoSubmissionResult $result): void
    {
        $sink = tmpfile();

        if ($sink === false) {
            throw new VideoGenerationException(__('Could not open a temporary file to receive the video.'));
        }

        try {
            fwrite($sink, (string) $result->inlineVideo);
            $this->storeCompletedVideo($record, $profile, $storage, VideoPollResult::completed(
                videoMimeType: $result->inlineMimeType ?: 'video/mp4',
                videoSizeBytes: strlen((string) $result->inlineVideo),
                meta: $result->meta,
            ), $sink);
        } finally {
            fclose($sink);
        }
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function poll(
        GeneratedVideo $record,
        array $profile,
        VideoGenerationClient $adapter,
        CompanyStorageService $storage,
        BusinessNotificationService $notifications,
    ): void {
        $record->forceFill(['poll_attempts' => $record->poll_attempts + 1])->save();

        // No adapter's poll() reads $request->sourceImage (only submit()
        // attaches it) — skip re-reading the file from storage on every one
        // of the potentially dozens of polls a single generation makes.
        $request = $this->buildRequest($record, $profile, sourceBytes: '');

        $sink = tmpfile();

        if ($sink === false) {
            throw new VideoGenerationException(__('Could not open a temporary file to receive the video.'));
        }

        try {
            $result = $adapter->poll($request, (string) $record->external_job_id, $sink);

            if ($result->isPending()) {
                $delay = $this->pollDelay($record);
                $record->forceFill(['next_poll_at' => now()->addSeconds($delay)])->save();
                $this->release($delay);

                return;
            }

            if ($result->isFailed()) {
                throw new VideoGenerationException($result->errorMessage ?: __('The video could not be generated. Please try again.'));
            }

            $this->storeCompletedVideo($record, $profile, $storage, $result, $sink);
            $this->notify($notifications, $record, success: true);
        } finally {
            fclose($sink);
        }
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  resource  $sink
     */
    protected function storeCompletedVideo(GeneratedVideo $record, array $profile, CompanyStorageService $storage, VideoPollResult $result, mixed $sink): void
    {
        rewind($sink);

        $filename = sprintf('ai-video-%d.%s', $record->getKey(), $this->extensionFor($result->videoMimeType));
        $path = $storage->putPublic($record->company, 'ai-generated-videos', $filename, $sink);

        rescue(
            fn () => Media::recordUpload($storage->publicDiskName(), $path, companyId: $record->company_id),
            report: false,
        );

        $record->forceFill([
            'status' => GeneratedVideo::STATUS_COMPLETED,
            'video_path' => $path,
            'video_mime_type' => $result->videoMimeType,
            'video_size_bytes' => $result->videoSizeBytes,
            'duration_seconds' => $result->durationSeconds !== null ? (int) round($result->durationSeconds) : null,
            'thumbnail_path' => $result->posterUrl ?: $record->source_image_path,
            'estimated_cost' => round((float) ($profile['cost_per_video'] ?? 0), 4),
            'provider_response' => $result->meta ?: null,
            'error_message' => null,
            'generated_at' => now(),
        ])->save();

        $cost = (float) ($profile['cost_per_video'] ?? 0);
        $this->logCall($record, $profile, ['status' => AiUsage::OK, 'units' => 1, 'cost_usd' => $cost > 0 ? $cost : null]);
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    protected function buildRequest(GeneratedVideo $record, array $profile, string $sourceBytes): VideoGenerationRequest
    {
        return new VideoGenerationRequest(
            prompt: (string) $record->prompt,
            model: filled($profile['model'] ?? null) ? $profile['model'] : null,
            apiKey: $profile['api_key'] ?? null,
            baseUrl: filled($profile['base_url'] ?? null) ? $profile['base_url'] : null,
            pollUrlTemplate: filled($profile['poll_url_template'] ?? null) ? $profile['poll_url_template'] : null,
            sourceImage: $sourceBytes,
            aspectRatio: $record->aspect_ratio ?: GeneratedVideo::DEFAULT_ASPECT_RATIO,
            durationPreset: $record->duration_preset ?: GeneratedVideo::DEFAULT_DURATION_PRESET,
            operation: $record->operation ?: GeneratedVideo::OPERATION_IMAGE_TO_VIDEO,
        );
    }

    protected function extensionFor(?string $mimeType): string
    {
        return match ($mimeType) {
            'video/webm' => 'webm',
            'video/quicktime' => 'mov',
            default => 'mp4',
        };
    }

    /**
     * Safety net for the edge case in retryUntil()'s docblock: when the
     * deadline elapses between releases, Laravel fails the job on its own
     * expiry check without ever calling handle() again, so the try/catch
     * there never runs and the row would otherwise be left stuck at
     * `processing` forever.
     */
    public function failed(?Throwable $exception): void
    {
        $this->inRequesterLocale(fn () => $this->markFailed($exception));
    }

    protected function markFailed(?Throwable $exception): void
    {
        $record = GeneratedVideo::withoutGlobalScopes()->with(['company', 'user'])->find($this->generatedVideoId);

        if (! $record || ! $record->company || $record->isTerminal()) {
            return;
        }

        app(CompanyContext::class)->set($record->company);

        try {
            $lastError = (string) data_get($record->provider_response, 'last_error');

            $record->forceFill([
                'status' => GeneratedVideo::STATUS_FAILED,
                'error_message' => __('The video did not finish in time.').($lastError !== '' ? " {$lastError}" : ''),
            ])->save();

            if (filled($record->external_job_id)) {
                app(AiUsage::class)->record((int) $record->company_id, AiUsage::VIDEO, [
                    'user_id' => $record->user_id,
                    'provider' => $record->api_format,
                    'model' => $record->model,
                    'status' => AiUsage::FAILED,
                    'error' => 'Stopped: it did not finish in time.',
                ]);
            }

            $this->notify(app(BusinessNotificationService::class), $record, success: false);
        } finally {
            app(CompanyContext::class)->clear();
        }
    }

    /**
     * One call to the video provider, for the AI usage log.
     *
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $fields
     */
    protected function logCall(GeneratedVideo $record, array $profile, array $fields): void
    {
        app(AiUsage::class)->record((int) $record->company_id, AiUsage::VIDEO, [
            'user_id' => $record->user_id,
            'provider' => $profile['api_format'],
            'model' => $profile['model'] ?: null,
            'cost_usd' => null,
            ...$fields,
        ]);
    }

    protected function notify(BusinessNotificationService $notifications, GeneratedVideo $record, bool $success): void
    {
        if (! $record->user) {
            return;
        }

        $url = rescue(fn (): string => VideoGeneration::getUrl(), rescue: null, report: false);

        $notifications->notifyUser(
            $record->user,
            'ai-video',
            $success ? __('Video ready') : __('Video generation failed'),
            $success
                ? __('Your video is ready in the Video Generation tool.')
                : ($record->error_message ?: __('The video could not be generated. Please try again.')),
            ['generated_video_id' => (string) $record->getKey(), 'company_id' => (string) $record->company_id],
            $url,
            $url ? __('Open Video Generation') : null,
        );
    }
}
