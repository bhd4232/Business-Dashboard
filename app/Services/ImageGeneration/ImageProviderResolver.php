<?php

namespace App\Services\ImageGeneration;

use App\Services\ImageGeneration\Providers\CustomOpenAiCompatibleProvider;
use App\Services\ImageGeneration\Providers\GoogleImageProvider;
use App\Services\ImageGeneration\Providers\OpenAiImageProvider;
use App\Services\ImageGeneration\Providers\OpenRouterImageProvider;
use App\Services\ImageGeneration\Providers\StabilityImageProvider;

/**
 * Picks the image-provider adapter for a stored profile's `api_format` —
 * same "resolve an implementation by a stored key" shape as
 * App\Services\PaymentGatewayResolver. Adding a provider later is one map
 * entry plus one adapter class.
 */
class ImageProviderResolver
{
    /** @var array<string, class-string<ImageGenerationClient>> */
    protected array $providers = [
        'openai' => OpenAiImageProvider::class,
        'google' => GoogleImageProvider::class,
        'stability' => StabilityImageProvider::class,
        'openrouter' => OpenRouterImageProvider::class,
        'custom' => CustomOpenAiCompatibleProvider::class,
    ];

    public function byFormat(string $apiFormat): ImageGenerationClient
    {
        $class = $this->providers[$apiFormat] ?? null;

        if ($class === null) {
            throw new ImageGenerationException(__('No image provider is registered for the ":format" format.', ['format' => $apiFormat]));
        }

        return app($class);
    }

    public function supports(string $apiFormat): bool
    {
        return array_key_exists($apiFormat, $this->providers);
    }

    /**
     * Whether a stored profile (its format and model) can run the operation
     * (self::OP_* — 'image_to_image', 'background_removal', ...).
     *
     * @param  array<string, mixed>  $profile
     */
    public function profileSupports(array $profile, string $operation): bool
    {
        $class = $this->providers[$profile['api_format'] ?? ''] ?? null;

        return $class !== null
            && ! ImageProviderSettingsService::isRetired($profile['api_format'])
            && app($class)->supportsOperation($operation, $profile['model'] ?? null);
    }
}
