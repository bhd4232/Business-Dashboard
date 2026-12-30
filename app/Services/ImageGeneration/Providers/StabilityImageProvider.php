<?php

namespace App\Services\ImageGeneration\Providers;

use App\Services\ImageGeneration\ImageGenerationException;
use App\Services\ImageGeneration\ImageGenerationRequest;
use App\Services\ImageGeneration\ImageGenerationResult;
use App\Services\ImageGeneration\ImageProviderSettingsService;

/**
 * Stability AI switched off its image API: every `/v2beta/stable-image`
 * endpoint answers 410 since 10 Dec 2026. The format is kept so stored
 * profiles (and their keys) still read, but nothing is sent any more.
 */
class StabilityImageProvider extends AbstractImageProvider
{
    protected function providerName(): string
    {
        return 'Stability AI';
    }

    public function generate(ImageGenerationRequest $request): ImageGenerationResult
    {
        throw new ImageGenerationException(ImageProviderSettingsService::retiredMessage('stability'));
    }
}
