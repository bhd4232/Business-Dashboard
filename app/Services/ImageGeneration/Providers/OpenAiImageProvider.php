<?php

namespace App\Services\ImageGeneration\Providers;

use App\Services\ImageGeneration\ImageGenerationException;
use App\Services\ImageGeneration\ImageGenerationRequest;
use App\Services\ImageGeneration\ImageGenerationResult;
use App\Support\SafeHttp;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * OpenAI Images API (`/v1/images/generations` and `/v1/images/edits`) with the
 * GPT Image models, which return base64 (`b64_json`); a URL answer (older
 * compatible servers) is downloaded here so the job only ever deals in bytes.
 */
class OpenAiImageProvider extends AbstractImageProvider
{
    public const DEFAULT_ENDPOINT = 'https://api.openai.com/v1/images/generations';

    public const DEFAULT_EDIT_ENDPOINT = 'https://api.openai.com/v1/images/edits';

    /** Sizes every GPT Image model takes. */
    protected const ALLOWED_SIZES = ['1024x1024', '1024x1536', '1536x1024', 'auto'];

    protected const BACKGROUND_PROMPT = 'Remove the background. Keep the main subject exactly as it is, with clean edges, and make every other part of the picture fully transparent.';

    protected int $timeoutSeconds = 180;

    protected function providerName(): string
    {
        return 'OpenAI';
    }

    protected function operations(?string $model = null): array
    {
        $operations = [ImageGenerationRequest::OP_GENERATE, ImageGenerationRequest::OP_IMAGE_TO_IMAGE];

        // GPT Image 2.6 can return a transparent background.
        if (preg_match('#^gpt-image-2\.6\b#i', (string) $model) === 1) {
            $operations[] = ImageGenerationRequest::OP_BACKGROUND_REMOVAL;
        }

        return $operations;
    }

    protected function requiresApiKey(): bool
    {
        return true;
    }

    protected function endpointFor(ImageGenerationRequest $request): string
    {
        return $request->endpoint(self::DEFAULT_ENDPOINT);
    }

    protected function editEndpointFor(ImageGenerationRequest $request): string
    {
        return self::DEFAULT_EDIT_ENDPOINT;
    }

    /** The multipart field for the source image; OpenAI takes a list. */
    protected function sourceField(): string
    {
        return 'image[]';
    }

    public function generate(ImageGenerationRequest $request): ImageGenerationResult
    {
        $this->assertOperationSupported($request);

        if ($this->requiresApiKey() && blank($request->apiKey)) {
            throw new ImageGenerationException(__(':provider needs an API key on the provider profile.', ['provider' => $this->providerName()]));
        }

        if ($request->operation !== ImageGenerationRequest::OP_GENERATE) {
            return $this->editImage($request);
        }

        $this->assertModelStillServed($request->model, $this->endpointFor($request));

        $response = $this->send(fn () => $this->http($request)->post($this->endpointFor($request), array_filter([
            'model' => $request->model,
            'prompt' => $request->prompt,
            'n' => max(1, min($request->count, 10)),
            'size' => $this->sizeFor($request->model, $request->size),
        ], fn ($value): bool => $value !== null && $value !== '')));

        $data = (array) $response->json('data', []);

        return new ImageGenerationResult(
            images: $this->requireImages($this->imagesFrom($data)),
            meta: array_filter([
                'provider' => $this->providerName(),
                'model' => $request->model,
                'usage' => $response->json('usage'),
                'revised_prompts' => collect($data)->pluck('revised_prompt')->filter()->values()->all() ?: null,
            ]),
        );
    }

    /**
     * `/v1/images/edits`: image-to-image (the source guided by the prompt) and,
     * on GPT Image 2.6, background removal (a transparent PNG).
     */
    protected function editImage(ImageGenerationRequest $request): ImageGenerationResult
    {
        $this->assertModelStillServed($request->model, $this->editEndpointFor($request));

        $source = (string) $request->referenceImage;
        $mime = $this->mimeType($source);
        $removingBackground = $request->operation === ImageGenerationRequest::OP_BACKGROUND_REMOVAL;

        $fields = array_filter([
            'model' => $request->model,
            'prompt' => $removingBackground ? self::BACKGROUND_PROMPT : $request->prompt,
            'n' => $removingBackground ? 1 : max(1, min($request->count, 10)),
            // "auto" keeps the source's own shape when only the background goes.
            'size' => $removingBackground ? 'auto' : $this->sizeFor($request->model, $request->size),
            'background' => $removingBackground ? 'transparent' : null,
            'output_format' => $removingBackground ? 'png' : null,
        ], fn ($value): bool => $value !== null && $value !== '');

        $response = $this->send(fn () => $this->http($request)
            ->attach($this->sourceField(), $source, 'source.'.str($mime)->after('/')->replace('jpeg', 'jpg'), ['Content-Type' => $mime])
            ->post($this->editEndpointFor($request), $fields));

        $data = (array) $response->json('data', []);

        return new ImageGenerationResult(
            images: $this->requireImages($this->imagesFrom($data)),
            meta: array_filter([
                'provider' => $this->providerName(),
                'model' => $request->model,
                'operation' => $request->operation,
                'usage' => $response->json('usage'),
            ]),
        );
    }

    /**
     * @param  array<int, mixed>  $data
     * @return array<int, string|null>
     */
    protected function imagesFrom(array $data): array
    {
        return collect($data)
            ->map(fn ($entry): ?string => $this->decodeBase64(data_get($entry, 'b64_json'))
                ?? $this->downloadUrl(data_get($entry, 'url')))
            ->all();
    }

    protected function http(ImageGenerationRequest $request): PendingRequest
    {
        $http = Http::timeout($this->timeoutSeconds)->acceptJson();

        return filled($request->apiKey)
            ? $http->withToken((string) $request->apiKey)
            : $http;
    }

    /**
     * The 2.5 and 2.6 models take any size whose sides are multiples of 16
     * (within OpenAI's limits); the others take the three fixed ones.
     */
    protected function sizeFor(string $model, string $size): string
    {
        if (preg_match('#^gpt-image-2\.[56]\b#i', $model) === 1 && preg_match('/^(\d+)x(\d+)$/', $size, $m) === 1) {
            [$width, $height] = [(int) $m[1], (int) $m[2]];
            $pixels = $width * $height;

            if ($width % 16 === 0 && $height % 16 === 0 && max($width, $height) <= 3840
                && max($width, $height) <= 3 * min($width, $height) && $pixels >= 655_360 && $pixels <= 8_294_400) {
                return $size;
            }
        }

        return $this->snapSize($size);
    }

    /** The fixed size closest to the asked shape, so a portrait stays a portrait. */
    protected function snapSize(string $size): string
    {
        if (in_array($size, self::ALLOWED_SIZES, true)) {
            return $size;
        }

        if (preg_match('/^(\d+)x(\d+)$/', $size, $m) !== 1 || (int) $m[2] === 0) {
            return '1024x1024';
        }

        $ratio = (int) $m[1] / (int) $m[2];

        return $ratio > 1.15 ? '1536x1024' : ($ratio < 0.87 ? '1024x1536' : '1024x1024');
    }

    protected function downloadUrl(mixed $url): ?string
    {
        if (! is_string($url) || ! str_starts_with($url, 'https://') || ! SafeHttp::allows($url)) {
            return null;
        }

        $body = $this->send(fn () => SafeHttp::client($this->timeoutSeconds)->get($url))->body();

        return $body !== '' ? $body : null;
    }
}
