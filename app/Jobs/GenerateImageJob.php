<?php

namespace App\Jobs;

use App\Filament\Pages\ImageGeneration;
use App\Jobs\Concerns\KeepsRequesterLocale;
use App\Models\GeneratedImage;
use App\Models\Media;
use App\Services\Ai\AiBudgetExceeded;
use App\Services\Ai\AiUsage;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\ImageGeneration\ImageGenerationException;
use App\Services\ImageGeneration\ImageGenerationRequest;
use App\Services\ImageGeneration\ImageProviderResolver;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use App\Services\ImageOptimizerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs one Image Generation request off the web request (a generation
 * commonly takes 10-60s). Resolves the chosen provider adapter, optimizes
 * every returned image to WebP, stores each through CompanyStorageService,
 * registers each in the company's Media Hub (so it is pickable from every
 * "Select From Media" field), updates the GeneratedImage row, and notifies
 * the requesting user on completion or failure.
 *
 * Handles all three operations (`generate`, `image_to_image`,
 * `background_removal`); the last two load their source bytes from the row's
 * `reference_image_path`.
 *
 * Sets/clears CompanyContext explicitly (CLAUDE.md rule for queued jobs) —
 * storage, Media Hub, and the row's own CompanyScope all depend on it.
 */
class GenerateImageJob implements ShouldQueue
{
    use KeepsRequesterLocale;
    use Queueable;

    /** A failed generation is surfaced to the user with its reason, not retried blindly. */
    public int $tries = 1;

    /** Several variations of a slow model can take minutes. */
    public int $timeout = 600;

    /** @param  ?float  $strength  image_to_image only: 0 (keep source) → 1 (ignore it) */
    public function __construct(public int $generatedImageId, public ?float $strength = null)
    {
        $this->rememberLocale();
    }

    public function handle(
        CompanyContext $context,
        ImageProviderSettingsService $providerSettings,
        ImageProviderResolver $resolver,
        ImageOptimizerService $optimizer,
        CompanyStorageService $storage,
        BusinessNotificationService $notifications,
    ): void {
        $this->inRequesterLocale(fn () => $this->process($context, $providerSettings, $resolver, $optimizer, $storage, $notifications));
    }

    protected function process(
        CompanyContext $context,
        ImageProviderSettingsService $providerSettings,
        ImageProviderResolver $resolver,
        ImageOptimizerService $optimizer,
        CompanyStorageService $storage,
        BusinessNotificationService $notifications,
    ): void {
        $record = GeneratedImage::withoutGlobalScopes()->with(['company', 'user'])->find($this->generatedImageId);

        if (! $record || ! $record->company) {
            return;
        }

        $context->set($record->company);

        try {
            $record->forceFill(['status' => GeneratedImage::STATUS_PROCESSING])->save();

            $profile = $providerSettings->find($record->company, $record->provider_profile_id);

            if ($profile === null) {
                throw new ImageGenerationException(__('The selected image provider profile no longer exists — reconfigure it on Settings → Integrations → Image Providers.'));
            }

            if (ImageProviderSettingsService::isRetired($profile['api_format'])) {
                throw new ImageGenerationException(ImageProviderSettingsService::retiredMessage($profile['api_format']));
            }

            if (! $providerSettings->isConfigured($profile)) {
                throw new ImageGenerationException(__('The selected image provider profile is missing a model or API key.'));
            }

            $operation = $record->operation ?: GeneratedImage::OPERATION_GENERATE;
            $adapter = $resolver->byFormat($profile['api_format']);

            if (! $adapter->supportsOperation($operation, $profile['model'])) {
                throw new ImageGenerationException(__(
                    'The ":provider" provider cannot do :operation. Pick a provider that supports it on Settings → Integrations → Image Providers.',
                    [
                        'provider' => $profile['label'],
                        'operation' => __(GeneratedImage::OPERATIONS[$operation] ?? $operation),
                    ],
                ));
            }

            $reference = null;

            if ($operation !== GeneratedImage::OPERATION_GENERATE) {
                $reference = $storage->readPublic($record->reference_image_path, $record->company);

                if (blank($reference)) {
                    throw new ImageGenerationException(__('The source image for this operation could not be found.'));
                }
            }

            $count = $operation === GeneratedImage::OPERATION_BACKGROUND_REMOVAL
                ? 1
                : max(1, min((int) $record->variations_requested, GeneratedImage::MAX_VARIATIONS));

            app(AiUsage::class)->ensureAllowed((int) $record->company_id, AiUsage::IMAGE, (string) $profile['model'], $record->user_id);
            $started = microtime(true);

            try {
                $result = $adapter->generate(new ImageGenerationRequest(
                    prompt: (string) $record->prompt,
                    model: (string) $profile['model'],
                    apiKey: $profile['api_key'] ?? null,
                    baseUrl: $profile['base_url'] ?: null,
                    size: $record->pixelSize(),
                    aspectRatio: $record->aspect_ratio ?: GeneratedImage::DEFAULT_ASPECT_RATIO,
                    count: $count,
                    operation: $operation,
                    referenceImage: $reference,
                    strength: $this->strength ?? 0.6,
                ));
            } catch (Throwable $exception) {
                $this->logCall($record, $profile, ['status' => AiUsage::FAILED, 'error' => $exception->getMessage(), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);

                throw $exception;
            }

            $costPerImage = (float) ($profile['cost_per_image'] ?? 0);
            $this->logCall($record, $profile, [
                'status' => AiUsage::OK,
                'units' => count($result->images),
                'cost_usd' => $costPerImage > 0 ? round($costPerImage * count($result->images), 6) : null,
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);

            $paths = [];

            foreach (array_values($result->images) as $index => $bytes) {
                $webp = $optimizer->optimizeBytes($bytes);
                $filename = sprintf('ai-%s-%d-%d.webp', $operation === GeneratedImage::OPERATION_GENERATE ? $record->context : $operation, $record->getKey(), $index + 1);
                $path = $storage->putPublic($record->company, 'ai-generated-images', $filename, $webp);
                $paths[] = $path;

                rescue(
                    fn () => Media::recordUpload($storage->publicDiskName(), $path, companyId: $record->company_id),
                    report: false,
                );
            }

            $record->forceFill([
                'status' => GeneratedImage::STATUS_COMPLETED,
                'output_paths' => $paths,
                'provider_label' => $profile['label'],
                'api_format' => $profile['api_format'],
                'model' => $profile['model'],
                'estimated_cost' => round(((float) ($profile['cost_per_image'] ?? 0)) * count($paths), 4),
                'provider_response' => $result->meta ?: null,
                'error_message' => null,
                'generated_at' => now(),
            ])->save();

            $this->notify($notifications, $record, success: true);
        } catch (Throwable $exception) {
            // A spent budget is the company's own limit, not a fault to report.
            if (! $exception instanceof AiBudgetExceeded) {
                report($exception);
            }

            $record->forceFill([
                'status' => GeneratedImage::STATUS_FAILED,
                'error_message' => $exception instanceof ImageGenerationException || $exception instanceof AiBudgetExceeded
                    ? $exception->getMessage()
                    : __('The image could not be generated. Please try again.'),
            ])->save();

            $this->notify($notifications, $record, success: false);
        } finally {
            $context->clear();
        }
    }

    /** A worker stopped for running too long must not leave the row "processing" for good. */
    public function failed(?Throwable $exception): void
    {
        $this->inRequesterLocale(fn () => $this->markFailed($exception));
    }

    protected function markFailed(?Throwable $exception): void
    {
        $record = GeneratedImage::withoutGlobalScopes()->with(['company', 'user'])->find($this->generatedImageId);

        if (! $record || ! $record->company || $record->isTerminal()) {
            return;
        }

        $context = app(CompanyContext::class);
        $context->set($record->company);

        try {
            $record->forceFill([
                'status' => GeneratedImage::STATUS_FAILED,
                'error_message' => __('The image took too long and was stopped. Please try again.'),
            ])->save();
            app(AiUsage::class)->record((int) $record->company_id, AiUsage::IMAGE, ['status' => AiUsage::FAILED, 'error' => 'Stopped: it took too long.', 'user_id' => $record->user_id, 'model' => $record->model]);

            $this->notify(app(BusinessNotificationService::class), $record, success: false);
        } finally {
            $context->clear();
        }
    }

    /**
     * One call to the image provider, for the AI usage log.
     *
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $fields
     */
    protected function logCall(GeneratedImage $record, array $profile, array $fields): void
    {
        app(AiUsage::class)->record((int) $record->company_id, AiUsage::IMAGE, [
            'user_id' => $record->user_id,
            'provider' => $profile['api_format'],
            'model' => $profile['model'] ?: null,
            'cost_usd' => null,
            ...$fields,
        ]);
    }

    protected function notify(BusinessNotificationService $notifications, GeneratedImage $record, bool $success): void
    {
        if (! $record->user) {
            return;
        }

        $url = rescue(fn (): string => ImageGeneration::getUrl(), rescue: null, report: false);

        $notifications->notifyUser(
            $record->user,
            'ai-image',
            $success ? __('Image ready') : __('Image generation failed'),
            $success
                ? ($record->isDerived()
                    ? __('Your :operation image is ready in the Image Generation tool.', ['operation' => mb_strtolower(__($record->operationLabel()))])
                    : __('Your ":context" image is ready in the Image Generation tool.', ['context' => __($record->contextLabel())]))
                : ($record->error_message ?: __('The image could not be generated. Please try again.')),
            ['generated_image_id' => (string) $record->getKey(), 'company_id' => (string) $record->company_id],
            $url,
            $url ? __('Open Image Generation') : null,
        );
    }
}
