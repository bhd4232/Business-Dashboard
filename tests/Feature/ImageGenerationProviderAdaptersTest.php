<?php

namespace Tests\Feature;

use App\Services\ImageGeneration\ImageGenerationException;
use App\Services\ImageGeneration\ImageGenerationRequest;
use App\Services\ImageGeneration\ImageProviderResolver;
use App\Services\ImageGeneration\Providers\CustomOpenAiCompatibleProvider;
use App\Services\ImageGeneration\Providers\GoogleImageProvider;
use App\Services\ImageGeneration\Providers\OpenAiImageProvider;
use App\Services\ImageGeneration\Providers\OpenRouterImageProvider;
use App\Services\ImageGeneration\Providers\StabilityImageProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImageGenerationProviderAdaptersTest extends TestCase
{
    private function pngBytes(int $w = 24, int $h = 24): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 12, 34, 56));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function request(array $overrides = []): ImageGenerationRequest
    {
        $get = fn (string $key, mixed $default): mixed => array_key_exists($key, $overrides) ? $overrides[$key] : $default;

        return new ImageGenerationRequest(
            prompt: $get('prompt', 'a red bicycle'),
            model: $get('model', 'gpt-image-2.5-flare'),
            apiKey: $get('apiKey', 'sk-test'),
            baseUrl: $get('baseUrl', null),
            size: $get('size', '1024x1024'),
            aspectRatio: $get('aspectRatio', '1:1'),
            count: $get('count', 1),
            operation: $get('operation', ImageGenerationRequest::OP_GENERATE),
            referenceImage: $get('referenceImage', null),
            strength: $get('strength', 0.6),
        );
    }

    public function test_openai_adapter_decodes_base64_images(): void
    {
        $png = $this->pngBytes();
        Http::fake([
            'api.openai.com/*' => Http::response(['data' => [['b64_json' => base64_encode($png)]], 'usage' => ['total_tokens' => 5]], 200),
        ]);

        $result = app(OpenAiImageProvider::class)->generate($this->request());

        $this->assertCount(1, $result->images);
        $this->assertSame($png, $result->images[0]);
        $this->assertSame('OpenAI', $result->meta['provider']);

        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer sk-test')
            && $request['prompt'] === 'a red bicycle');
    }

    public function test_openai_adapter_downloads_a_url_response(): void
    {
        $png = $this->pngBytes();
        Http::fake([
            'api.openai.com/*' => Http::response(['data' => [['url' => 'https://cdn.example/img.png']]], 200),
            'cdn.example/*' => Http::response($png, 200),
        ]);

        $result = app(OpenAiImageProvider::class)->generate($this->request());

        $this->assertSame($png, $result->images[0]);
    }

    public function test_openai_adapter_turns_an_http_error_into_a_readable_exception(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Invalid API key']], 401)]);

        $this->expectException(ImageGenerationException::class);
        $this->expectExceptionMessageMatches('/Invalid API key/');

        app(OpenAiImageProvider::class)->generate($this->request());
    }

    public function test_openai_adapter_rejects_an_empty_image_list(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['data' => []], 200)]);

        $this->expectException(ImageGenerationException::class);
        $this->expectExceptionMessageMatches('/no image data/');

        app(OpenAiImageProvider::class)->generate($this->request());
    }

    public function test_openai_adapter_requires_an_api_key(): void
    {
        Http::fake();

        $this->expectException(ImageGenerationException::class);
        $this->expectExceptionMessageMatches('/needs an API key/');

        app(OpenAiImageProvider::class)->generate($this->request(['apiKey' => null]));
    }

    public function test_custom_adapter_requires_a_base_url_but_not_a_key(): void
    {
        $png = $this->pngBytes();
        Http::fake(['self-hosted.local/*' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);

        $result = app(CustomOpenAiCompatibleProvider::class)->generate($this->request([
            'apiKey' => null,
            'baseUrl' => 'https://self-hosted.local/v1/images/generations',
            'model' => 'sdxl',
        ]));

        $this->assertSame($png, $result->images[0]);
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://self-hosted.local/'));

        $this->expectException(ImageGenerationException::class);
        app(CustomOpenAiCompatibleProvider::class)->generate($this->request(['baseUrl' => null]));
    }

    private function geminiReply(string $png): array
    {
        return ['steps' => [
            ['type' => 'thought', 'content' => [['type' => 'text', 'text' => 'planning']]],
            ['type' => 'model_output', 'content' => [['type' => 'image', 'mime_type' => 'image/png', 'data' => base64_encode($png)]]],
        ], 'usage' => ['total_tokens' => 1120]];
    }

    public function test_google_adapter_uses_the_interactions_api_with_the_key_in_a_header(): void
    {
        $png = $this->pngBytes();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiReply($png), 200)]);

        $result = app(GoogleImageProvider::class)->generate($this->request([
            'model' => 'gemini-3.1-flash-image',
            'apiKey' => 'goog-key',
            'aspectRatio' => '4:5',
            'count' => 2,
            // An address saved for the old Imagen call is not used.
            'baseUrl' => 'https://generativelanguage.googleapis.com/v1beta/models/imagen-4.0-generate-001:predict',
        ]));

        $this->assertSame([$png, $png], $result->images);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/interactions'
            && $request->hasHeader('x-goog-api-key', 'goog-key')
            && $request->hasHeader('Api-Revision', '2026-05-20')
            && $request['store'] === false
            && $request['input'] === [['type' => 'text', 'text' => 'a red bicycle']]
            && $request['response_format'] === ['type' => 'image', 'mime_type' => 'image/png', 'aspect_ratio' => '4:5', 'image_size' => '1K']);
    }

    public function test_google_edits_a_source_image_and_only_nano_banana_3_removes_backgrounds(): void
    {
        $png = $this->pngBytes();
        $source = $this->pngBytes(32, 18);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiReply($png), 200)]);

        app(GoogleImageProvider::class)->generate($this->request([
            'operation' => ImageGenerationRequest::OP_BACKGROUND_REMOVAL,
            'referenceImage' => $source,
            'apiKey' => 'goog-key',
            'model' => 'gemini-nano-banana-3',
            'count' => 3,
        ]));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['input'][1] === ['type' => 'image', 'mime_type' => 'image/png', 'data' => base64_encode($source)]
            && $request['response_format']['background'] === 'transparent'
            && $request['response_format']['aspect_ratio'] === '16:9');

        $this->expectException(ImageGenerationException::class);
        $this->expectExceptionMessageMatches('/does not support/');
        app(GoogleImageProvider::class)->generate($this->request([
            'operation' => ImageGenerationRequest::OP_BACKGROUND_REMOVAL,
            'referenceImage' => $source,
            'apiKey' => 'goog-key',
            'model' => 'gemini-3.1-flash-image',
        ]));
    }

    public function test_google_says_why_no_image_came_back(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['steps' => [
            ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'I cannot draw that.']]],
        ]], 200)]);

        $this->expectException(ImageGenerationException::class);
        $this->expectExceptionMessage('I cannot draw that.');

        app(GoogleImageProvider::class)->generate($this->request(['model' => 'gemini-3.1-flash-image', 'apiKey' => 'goog-key']));
    }

    public function test_a_switched_off_model_is_refused_with_its_replacement_before_any_call(): void
    {
        Http::fake();

        foreach ([[GoogleImageProvider::class, 'imagen-4.0-generate-001', 'gemini-nano-banana-3'], [OpenAiImageProvider::class, 'dall-e-3', 'gpt-image-2.6-flare']] as [$provider, $model, $replacement]) {
            try {
                app($provider)->generate($this->request(['model' => $model, 'apiKey' => 'k']));
                $this->fail("{$model} was not refused.");
            } catch (ImageGenerationException $exception) {
                $this->assertStringContainsString($replacement, $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_stability_is_switched_off_and_sends_nothing(): void
    {
        Http::fake();

        foreach ([ImageGenerationRequest::OP_GENERATE, ImageGenerationRequest::OP_IMAGE_TO_IMAGE, ImageGenerationRequest::OP_BACKGROUND_REMOVAL] as $operation) {
            try {
                app(StabilityImageProvider::class)->generate($this->request([
                    'operation' => $operation,
                    'referenceImage' => $this->pngBytes(8, 8),
                    'apiKey' => 'stab-key',
                    'model' => 'core',
                ]));
                $this->fail('Stability AI was not refused.');
            } catch (ImageGenerationException $exception) {
                $this->assertStringContainsString('Stability AI switched off', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_resolver_maps_formats_to_adapters(): void
    {
        $resolver = app(ImageProviderResolver::class);

        $this->assertInstanceOf(OpenAiImageProvider::class, $resolver->byFormat('openai'));
        $this->assertInstanceOf(GoogleImageProvider::class, $resolver->byFormat('google'));
        $this->assertInstanceOf(StabilityImageProvider::class, $resolver->byFormat('stability'));
        $this->assertInstanceOf(OpenRouterImageProvider::class, $resolver->byFormat('openrouter'));
        $this->assertInstanceOf(CustomOpenAiCompatibleProvider::class, $resolver->byFormat('custom'));
        $this->assertFalse($resolver->supports('midjourney'));

        $this->expectException(ImageGenerationException::class);
        $resolver->byFormat('midjourney');
    }

    public function test_operation_support_depends_on_the_provider_and_the_model(): void
    {
        $i2i = ImageGenerationRequest::OP_IMAGE_TO_IMAGE;
        $bg = ImageGenerationRequest::OP_BACKGROUND_REMOVAL;
        $resolver = app(ImageProviderResolver::class);
        $can = fn (string $format, string $model, string $operation): bool => $resolver->profileSupports(['api_format' => $format, 'model' => $model], $operation);

        $this->assertTrue($can('openai', 'gpt-image-2.5-flare', $i2i));
        $this->assertFalse($can('openai', 'gpt-image-2.5-flare', $bg));
        $this->assertTrue($can('openai', 'gpt-image-2.6-sunburst', $bg));
        $this->assertTrue($can('custom', 'sdxl', $i2i));
        $this->assertFalse($can('custom', 'gpt-image-2.6-sunburst', $bg));
        $this->assertTrue($can('google', 'gemini-3.1-flash-image', $i2i));
        $this->assertFalse($can('google', 'gemini-3.1-flash-image', $bg));
        $this->assertTrue($can('google', 'gemini-nano-banana-3', $bg));
        $this->assertFalse($can('google', 'imagen-4.0-generate-001', $i2i));
        $this->assertTrue($can('openrouter', 'google/gemini-2.5-flash-image', $i2i));
        $this->assertFalse($can('openrouter', 'google/gemini-2.5-flash-image', $bg));
        $this->assertFalse($can('stability', 'sd3.5-medium', $i2i));
        $this->assertFalse($can('stability', 'sd3.5-medium', $bg));
    }

    public function test_openai_keeps_the_asked_shape_and_removes_backgrounds_with_2_6(): void
    {
        $png = $this->pngBytes();
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);
        $sent = function (array $request): Request {
            app(OpenAiImageProvider::class)->generate($this->request($request));

            return Http::recorded()->last()[0];
        };

        // The 2.5 and 2.6 models take the app's own sizes; the others take the closest fixed one.
        $this->assertSame('768x1344', $sent(['size' => '768x1344'])['size']);
        $this->assertSame('1024x1536', $sent(['size' => '768x1344', 'model' => 'gpt-image-2'])['size']);
        $this->assertSame('1536x1024', $sent(['size' => '1216x832', 'model' => 'gpt-image-2'])['size']);

        $cutOut = collect($sent([
            'operation' => ImageGenerationRequest::OP_BACKGROUND_REMOVAL,
            'referenceImage' => $this->pngBytes(8, 8),
            'model' => 'gpt-image-2.6-flare',
            'prompt' => '',
        ])->data())->pluck('contents', 'name');

        $this->assertSame('transparent', $cutOut['background']);
        $this->assertSame('png', $cutOut['output_format']);
        $this->assertSame('auto', $cutOut['size']);
        $this->assertStringContainsString('Remove the background', $cutOut['prompt']);
        $this->assertTrue($cutOut->has('image[]'));
    }

    public function test_openai_image_to_image_posts_the_source_to_the_edits_endpoint(): void
    {
        $png = $this->pngBytes();
        Http::fake(['api.openai.com/v1/images/edits' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);

        $result = app(OpenAiImageProvider::class)->generate($this->request([
            'operation' => ImageGenerationRequest::OP_IMAGE_TO_IMAGE,
            'referenceImage' => $this->pngBytes(8, 8),
            'prompt' => 'make it night',
        ]));

        $this->assertSame($png, $result->images[0]);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/v1/images/edits')
            && $request->hasHeader('Authorization', 'Bearer sk-test')
            && collect($request->data())->contains(fn ($part) => ($part['name'] ?? null) === 'prompt' && $part['contents'] === 'make it night'));
    }

    public function test_openai_image_to_image_needs_a_source_image(): void
    {
        Http::fake();

        $this->expectException(ImageGenerationException::class);
        $this->expectExceptionMessageMatches('/needs a source image/');

        app(OpenAiImageProvider::class)->generate($this->request([
            'operation' => ImageGenerationRequest::OP_IMAGE_TO_IMAGE,
            'referenceImage' => null,
        ]));
    }

    public function test_custom_provider_derives_its_edits_endpoint_from_the_base_url(): void
    {
        $png = $this->pngBytes();
        Http::fake(['self-hosted.local/v1/images/edits' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);

        $result = app(CustomOpenAiCompatibleProvider::class)->generate($this->request([
            'operation' => ImageGenerationRequest::OP_IMAGE_TO_IMAGE,
            'referenceImage' => $this->pngBytes(8, 8),
            'apiKey' => null,
            'baseUrl' => 'https://self-hosted.local/v1/images/generations',
            'model' => 'sdxl',
        ]));

        $this->assertSame($png, $result->images[0]);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://self-hosted.local/v1/images/edits');
    }

    public function test_openrouter_adapter_posts_to_the_images_endpoint_and_decodes_base64(): void
    {
        $png = $this->pngBytes();
        Http::fake(['openrouter.ai/api/v1/images' => Http::response(['data' => [['b64_json' => base64_encode($png), 'media_type' => 'image/png']], 'usage' => ['cost' => 0.01]], 200)]);

        $result = app(OpenRouterImageProvider::class)->generate($this->request([
            'model' => 'google/gemini-2.5-flash-image',
            'apiKey' => 'sk-or-test',
        ]));

        $this->assertSame($png, $result->images[0]);
        $this->assertSame('OpenRouter', $result->meta['provider']);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://openrouter.ai/api/v1/images'
            && $request->hasHeader('Authorization', 'Bearer sk-or-test')
            && $request['model'] === 'google/gemini-2.5-flash-image'
            && $request['aspect_ratio'] === '1:1'
            && ! array_key_exists('input_references', $request->data()));
    }

    public function test_openrouter_image_to_image_sends_the_source_as_an_input_reference(): void
    {
        $png = $this->pngBytes();
        $reference = $this->pngBytes(8, 8);
        Http::fake(['openrouter.ai/api/v1/images' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);

        $result = app(OpenRouterImageProvider::class)->generate($this->request([
            'operation' => ImageGenerationRequest::OP_IMAGE_TO_IMAGE,
            'referenceImage' => $reference,
            'apiKey' => 'sk-or-test',
        ]));

        $this->assertSame($png, $result->images[0]);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://openrouter.ai/api/v1/images'
            && data_get($request->data(), 'input_references.0.type') === 'image_url'
            && data_get($request->data(), 'input_references.0.image_url.url') === 'data:image/png;base64,'.base64_encode($reference));
    }

    /**
     * Admins commonly enter the bare API root (the convention every
     * OpenAI-SDK-compatible client documents), not the full `/images` path —
     * confirms that override is completed rather than used verbatim.
     */
    public function test_openrouter_adapter_appends_images_to_a_bare_base_url_override(): void
    {
        $png = $this->pngBytes();
        Http::fake(['openrouter.ai/api/v1/images' => Http::response(['data' => [['b64_json' => base64_encode($png)]]], 200)]);

        app(OpenRouterImageProvider::class)->generate($this->request([
            'apiKey' => 'sk-or-test',
            'baseUrl' => 'https://openrouter.ai/api/v1',
        ]));

        Http::assertSent(fn ($request): bool => $request->url() === 'https://openrouter.ai/api/v1/images');
    }

    public function test_openrouter_adapter_requires_an_api_key(): void
    {
        Http::fake();

        $this->expectException(ImageGenerationException::class);
        $this->expectExceptionMessageMatches('/needs an API key/');

        app(OpenRouterImageProvider::class)->generate($this->request(['apiKey' => null]));
    }
}
