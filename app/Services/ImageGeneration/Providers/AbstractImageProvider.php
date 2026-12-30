<?php

namespace App\Services\ImageGeneration\Providers;

use App\Services\ImageGeneration\ImageGenerationClient;
use App\Services\ImageGeneration\ImageGenerationException;
use App\Services\ImageGeneration\ImageGenerationRequest;
use App\Support\AiModelCatalog;
use App\Support\SecretScrubber;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Shared plumbing for the concrete provider adapters: turning HTTP failures
 * and empty responses into a single, user-readable ImageGenerationException,
 * and decoding base64 image payloads.
 */
abstract class AbstractImageProvider implements ImageGenerationClient
{
    protected int $timeoutSeconds = 120;

    abstract protected function providerName(): string;

    /**
     * Operations this adapter can run with a model. Text-to-image only by default;
     * subclasses widen it.
     *
     * @return array<int, string>
     */
    protected function operations(?string $model = null): array
    {
        return [ImageGenerationRequest::OP_GENERATE];
    }

    public function supportsOperation(string $operation, ?string $model = null): bool
    {
        return in_array($operation, $this->operations($model), true);
    }

    /** Refuses a model the provider has switched off before calling the provider's own address. */
    protected function assertModelStillServed(string $model, string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (in_array($host, ['api.openai.com', 'generativelanguage.googleapis.com'], true) && AiModelCatalog::isRetired($model)) {
            throw new ImageGenerationException((string) AiModelCatalog::message($model));
        }
    }

    /** The source image's own type, so it is not sent under the wrong one. */
    protected function mimeType(string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);

        return is_array($info) && ! empty($info['mime']) ? $info['mime'] : 'image/png';
    }

    protected function assertOperationSupported(ImageGenerationRequest $request): void
    {
        if (! $this->supportsOperation($request->operation, $request->model)) {
            throw new ImageGenerationException(
                __(':provider does not support the ":operation" operation.', ['provider' => $this->providerName(), 'operation' => $request->operation])
            );
        }

        if ($request->requiresReferenceImage() && blank($request->referenceImage)) {
            throw new ImageGenerationException(__(':provider needs a source image for that operation.', ['provider' => $this->providerName()]));
        }
    }

    /**
     * @param  callable():Response  $send
     */
    protected function send(callable $send): Response
    {
        try {
            $response = $send();
        } catch (ImageGenerationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // No previous exception: its message and trace can carry a key that a custom address holds.
            throw new ImageGenerationException(
                __(':provider could not be reached: :error', ['provider' => $this->providerName(), 'error' => SecretScrubber::scrub($exception->getMessage())])
            );
        }

        if ($response->failed()) {
            throw new ImageGenerationException(
                __(':provider rejected the request (HTTP :status): :error', ['provider' => $this->providerName(), 'status' => $response->status(), 'error' => $this->summarize($response)])
            );
        }

        return $response;
    }

    protected function summarize(Response $response): string
    {
        $json = rescue(fn (): mixed => $response->json(), rescue: null, report: false);

        foreach ([['error', 'message'], ['error'], ['message'], ['detail'], ['errors', 0, 'message']] as $path) {
            $value = data_get($json, implode('.', $path));

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return str(trim((string) $response->body()))->limit(300)->toString() ?: 'no error detail returned.';
    }

    protected function decodeBase64(?string $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        // Some providers prefix a data URI.
        if (str_contains($value, ',') && str_starts_with($value, 'data:')) {
            $value = substr($value, strpos($value, ',') + 1);
        }

        $decoded = base64_decode(trim($value), true);

        return $decoded === false || $decoded === '' ? null : $decoded;
    }

    /**
     * @param  array<int, string|null>  $images
     */
    protected function requireImages(array $images): array
    {
        $images = array_values(array_filter($images, fn ($image): bool => is_string($image) && $image !== ''));

        if ($images === []) {
            throw new ImageGenerationException(__(':provider returned no image data.', ['provider' => $this->providerName()]));
        }

        return $images;
    }
}
