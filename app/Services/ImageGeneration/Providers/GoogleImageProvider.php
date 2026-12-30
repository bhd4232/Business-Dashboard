<?php

namespace App\Services\ImageGeneration\Providers;

use App\Services\ImageGeneration\ImageGenerationException;
use App\Services\ImageGeneration\ImageGenerationRequest;
use App\Services\ImageGeneration\ImageGenerationResult;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Google's Gemini image models ("Nano Banana") through the Interactions API
 * (`POST /v1beta/interactions`). Imagen's `:predict` endpoint was switched off
 * on 17 Aug 2026. The API key goes in the `x-goog-api-key` header (never the
 * URL), and `store: false` keeps the request out of Google's saved history.
 *
 * Request:  { model, input: [{type: text}, {type: image, mime_type, data}],
 *             response_format: {type: image, mime_type, aspect_ratio, image_size} }
 * Response: { steps: [{type: model_output, content: [{type: image, data}]}] }
 *
 * One request makes one image, so several variations are several requests.
 */
class GoogleImageProvider extends AbstractImageProvider
{
    public const DEFAULT_BASE = 'https://generativelanguage.googleapis.com/v1beta';

    public const API_REVISION = '2026-05-20';

    /** The only model that can return a transparent background (PNG). */
    public const TRANSPARENT_MODEL = 'gemini-nano-banana-3';

    protected const ALLOWED_RATIOS = ['1:1', '2:3', '3:2', '3:4', '4:3', '4:5', '5:4', '9:16', '16:9', '21:9'];

    protected const BACKGROUND_PROMPT = 'Remove the background. Keep the main subject exactly as it is, with clean edges, and make every other part of the picture fully transparent.';

    protected int $timeoutSeconds = 180;

    protected function providerName(): string
    {
        return 'Google Gemini';
    }

    protected function operations(?string $model = null): array
    {
        $model = strtolower(preg_replace('#^models/#', '', trim((string) $model)));

        // An old Imagen profile never edited pictures (and Imagen is switched off).
        if (str_starts_with($model, 'imagen')) {
            return [ImageGenerationRequest::OP_GENERATE];
        }

        $operations = [ImageGenerationRequest::OP_GENERATE, ImageGenerationRequest::OP_IMAGE_TO_IMAGE];

        if ($model === self::TRANSPARENT_MODEL) {
            $operations[] = ImageGenerationRequest::OP_BACKGROUND_REMOVAL;
        }

        return $operations;
    }

    public function generate(ImageGenerationRequest $request): ImageGenerationResult
    {
        $this->assertOperationSupported($request);

        if (blank($request->apiKey)) {
            throw new ImageGenerationException(__(':provider needs an API key on the provider profile.', ['provider' => $this->providerName()]));
        }

        if (blank($request->model)) {
            throw new ImageGenerationException(__(':provider needs a model (e.g. :example) on the provider profile.', ['provider' => $this->providerName(), 'example' => 'gemini-3.1-flash-image']));
        }

        $endpoint = $this->endpoint($request);
        $this->assertModelStillServed($request->model, $endpoint);

        $payload = $this->payload($request);
        $count = $request->operation === ImageGenerationRequest::OP_BACKGROUND_REMOVAL ? 1 : max(1, min($request->count, 4));
        $images = [];
        $usage = [];

        foreach (range(1, $count) as $ignored) {
            $response = $this->send(fn () => Http::withHeaders([
                'x-goog-api-key' => (string) $request->apiKey,
                'Api-Revision' => self::API_REVISION,
            ])->timeout($this->timeoutSeconds)->acceptJson()->post($endpoint, $payload));

            $found = $this->imagesFrom($response);

            if ($found === [] && $images === []) {
                throw new ImageGenerationException($this->noImageMessage($response));
            }

            $images = [...$images, ...$found];
            $usage[] = $response->json('usage');
        }

        return new ImageGenerationResult(
            images: $this->requireImages($images),
            meta: array_filter([
                'provider' => 'google',
                'model' => $request->model,
                'operation' => $request->operation,
                'usage' => array_values(array_filter($usage)) ?: null,
            ]),
        );
    }

    /** @return array<string, mixed> */
    protected function payload(ImageGenerationRequest $request): array
    {
        $removingBackground = $request->operation === ImageGenerationRequest::OP_BACKGROUND_REMOVAL;
        $prompt = $removingBackground ? self::BACKGROUND_PROMPT : ($request->prompt !== '' ? $request->prompt : 'Refine this image.');
        $input = [['type' => 'text', 'text' => $prompt]];
        $ratio = $this->snapRatio($request->aspectRatio);

        if ($request->requiresReferenceImage()) {
            $source = (string) $request->referenceImage;
            $input[] = ['type' => 'image', 'mime_type' => $this->mimeType($source), 'data' => base64_encode($source)];

            if ($removingBackground) {
                $ratio = $this->closestRatio($source) ?? $ratio;
            }
        }

        return [
            'model' => preg_replace('#^models/#', '', trim($request->model)),
            'input' => $input,
            'response_format' => array_filter([
                'type' => 'image',
                'mime_type' => 'image/png',
                'aspect_ratio' => $ratio,
                'image_size' => '1K',
                'background' => $removingBackground ? 'transparent' : null,
            ]),
            'store' => false,
        ];
    }

    /**
     * The profile's Base URL may be the API root; an address saved for the old
     * Imagen `:predict` call does not fit the Interactions API and is ignored.
     */
    protected function endpoint(ImageGenerationRequest $request): string
    {
        $base = trim((string) $request->baseUrl);

        if ($base === '' || str_contains($base, ':predict')) {
            $base = self::DEFAULT_BASE;
        }

        $base = preg_replace('#/models$#', '', rtrim($base, '/'));

        return str_ends_with($base, '/interactions') ? $base : $base.'/interactions';
    }

    /** @return array<int, string> */
    protected function imagesFrom(Response $response): array
    {
        return collect($this->outputParts($response))
            ->where('type', 'image')
            ->map(fn (array $part): ?string => $this->decodeBase64($part['data'] ?? null))
            ->filter()
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    protected function outputParts(Response $response): array
    {
        return collect((array) $response->json('steps', []))
            ->where('type', 'model_output')
            ->flatMap(fn (array $step): array => (array) ($step['content'] ?? []))
            ->filter(fn ($part): bool => is_array($part))
            ->values()
            ->all();
    }

    /** The model usually says in words why it made no picture. */
    protected function noImageMessage(Response $response): string
    {
        $said = str(collect($this->outputParts($response))->where('type', 'text')->pluck('text')->implode(' '))->squish()->limit(300)->toString();

        return __(':provider returned no image data.', ['provider' => $this->providerName()]).($said !== '' ? ' '.__('It said: :text', ['text' => $said]) : '');
    }

    protected function snapRatio(string $ratio): string
    {
        return in_array($ratio, self::ALLOWED_RATIOS, true) ? $ratio : '1:1';
    }

    /** The allowed ratio nearest the source picture's own shape. */
    protected function closestRatio(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);

        if (! is_array($info) || $info[0] <= 0 || $info[1] <= 0) {
            return null;
        }

        $source = log($info[0] / $info[1]);

        return collect(self::ALLOWED_RATIOS)->sortBy(function (string $ratio) use ($source): float {
            [$width, $height] = array_map('intval', explode(':', $ratio));

            return abs(log($width / $height) - $source);
        })->first();
    }
}
