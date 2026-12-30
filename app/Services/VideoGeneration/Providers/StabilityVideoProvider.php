<?php

namespace App\Services\VideoGeneration\Providers;

use App\Services\VideoGeneration\VideoGenerationException;
use App\Services\VideoGeneration\VideoGenerationRequest;
use App\Services\VideoGeneration\VideoPollResult;
use App\Services\VideoGeneration\VideoProviderSettingsService;
use App\Services\VideoGeneration\VideoSubmissionResult;

/**
 * Stability AI stopped its image-to-video service (Stable Video, 24 Jul 2025).
 * The format is kept so stored profiles (and their keys) still read, but
 * nothing is sent any more.
 */
class StabilityVideoProvider extends AbstractVideoProvider
{
    protected function providerName(): string
    {
        return 'Stability AI';
    }

    public function submit(VideoGenerationRequest $request): VideoSubmissionResult
    {
        throw new VideoGenerationException(VideoProviderSettingsService::retiredMessage('stability'));
    }

    public function poll(VideoGenerationRequest $request, string $externalJobId, mixed $sink): VideoPollResult
    {
        throw new VideoGenerationException(VideoProviderSettingsService::retiredMessage('stability'));
    }
}
