<?php

namespace Tests\Feature;

use App\Services\VideoGeneration\Providers\CustomVideoProvider;
use App\Services\VideoGeneration\Providers\GoogleVideoProvider;
use App\Services\VideoGeneration\Providers\StabilityVideoProvider;
use App\Services\VideoGeneration\TransientVideoException;
use App\Services\VideoGeneration\VideoGenerationException;
use App\Services\VideoGeneration\VideoGenerationRequest;
use App\Services\VideoGeneration\VideoPollResult;
use App\Services\VideoGeneration\VideoProviderResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VideoGenerationProviderAdaptersTest extends TestCase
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

    private function request(array $overrides = []): VideoGenerationRequest
    {
        $get = fn (string $key, mixed $default): mixed => array_key_exists($key, $overrides) ? $overrides[$key] : $default;

        return new VideoGenerationRequest(
            prompt: $get('prompt', 'slow push in on the product'),
            model: $get('model', null),
            apiKey: $get('apiKey', 'sk-test'),
            baseUrl: $get('baseUrl', null),
            pollUrlTemplate: $get('pollUrlTemplate', null),
            sourceImage: $get('sourceImage', $this->pngBytes()),
            aspectRatio: $get('aspectRatio', '16:9'),
            durationPreset: $get('durationPreset', 'standard'),
            operation: $get('operation', VideoGenerationRequest::OP_IMAGE_TO_VIDEO),
        );
    }

    /** @return resource */
    private function sink()
    {
        return tmpfile();
    }

    public function test_stability_is_switched_off_and_sends_nothing(): void
    {
        Http::fake();

        foreach (['submit', 'poll'] as $call) {
            try {
                $call === 'submit'
                    ? app(StabilityVideoProvider::class)->submit($this->request())
                    : app(StabilityVideoProvider::class)->poll($this->request(), 'job-123', $this->sink());
                $this->fail('Stability AI was not refused.');
            } catch (VideoGenerationException $exception) {
                $this->assertStringContainsString('Stability AI switched off', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    /** @return array<string, mixed> */
    private function interaction(array $video, string $status = 'completed'): array
    {
        return ['id' => 'int-1', 'status' => $status, 'steps' => [
            ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => 'prompt']]],
            ['type' => 'model_output', 'content' => [['type' => 'video', 'mime_type' => 'video/mp4', ...$video]]],
        ]];
    }

    public function test_google_asks_for_a_background_render_delivered_as_a_file(): void
    {
        Http::fake(['generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['id' => 'int-1', 'status' => 'in_progress'], 200)]);

        $result = app(GoogleVideoProvider::class)->submit($this->request(['apiKey' => 'goog-key', 'aspectRatio' => '9:16', 'durationPreset' => 'short']));

        $this->assertSame('interaction:int-1', $result->externalJobId);
        $this->assertNull($result->inlineVideo);
        Http::assertSent(fn ($request): bool => $request->hasHeader('x-goog-api-key', 'goog-key')
            && $request['model'] === 'gemini-omni-1.2-flash'
            && $request['background'] === true
            && $request['store'] === true
            && $request['input'][0]['type'] === 'image'
            && $request['input'][0]['mime_type'] === 'image/png'
            && $request['input'][1]['text'] === 'slow push in on the product'
            && $request['response_format'] === ['type' => 'video', 'aspect_ratio' => '9:16', 'resolution' => '720p', 'duration' => '5s', 'delivery' => 'uri']);
    }

    public function test_google_waits_in_the_request_when_a_background_render_is_refused(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'background is not supported for this model']], 400)
            ->push($this->interaction(['uri' => 'https://generativelanguage.googleapis.com/v1beta/files/clip-1:download?alt=media']), 200)]);

        $result = app(GoogleVideoProvider::class)->submit($this->request());

        $this->assertSame('file:files/clip-1', $result->externalJobId);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => $request['background'] === false);
    }

    public function test_google_takes_an_inline_clip_and_deletes_the_stored_copy(): void
    {
        $video = random_bytes(512);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->interaction(['data' => base64_encode($video)]), 200)]);

        $result = app(GoogleVideoProvider::class)->submit($this->request());

        $this->assertSame($video, $result->inlineVideo);
        $this->assertSame('video/mp4', $result->inlineMimeType);
        Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/interactions/int-1'));
    }

    public function test_google_waits_then_downloads_the_file_and_removes_it(): void
    {
        $video = random_bytes(2048);
        $ready = false;
        Http::fake(function (Request $request) use (&$ready, $video) {
            return match (true) {
                $request->method() === 'DELETE' => Http::response([], 200),
                str_contains($request->url(), '/files/clip-1:download') => Http::response($video, 200),
                str_ends_with($request->url(), '/files/clip-1') => Http::response(['name' => 'files/clip-1', 'state' => 'ACTIVE'], 200),
                default => Http::response($ready
                    ? $this->interaction(['uri' => 'https://generativelanguage.googleapis.com/v1beta/files/clip-1'])
                    : ['id' => 'int-1', 'status' => 'in_progress'], 200),
            };
        });

        $adapter = app(GoogleVideoProvider::class);
        $this->assertTrue($adapter->poll($this->request(), 'interaction:int-1', $this->sink())->isPending());

        $ready = true;
        $sink = $this->sink();
        $result = $adapter->poll($this->request(['apiKey' => 'goog-key']), 'interaction:int-1', $sink);

        $this->assertTrue($result->isCompleted());
        $this->assertSame(strlen($video), $result->videoSizeBytes);
        rewind($sink);
        $this->assertSame($video, stream_get_contents($sink));
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/files/clip-1:download?alt=media')
            && $request->hasHeader('x-goog-api-key', 'goog-key'));
        Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/files/clip-1'));
    }

    public function test_google_says_why_no_video_came(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['id' => 'int-1', 'status' => 'completed', 'steps' => [
            ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'I cannot animate this.']]],
        ]], 200)]);

        $result = app(GoogleVideoProvider::class)->poll($this->request(), 'interaction:int-1', $this->sink());

        $this->assertTrue($result->isFailed());
        $this->assertStringContainsString('I cannot animate this.', (string) $result->errorMessage);
    }

    public function test_google_refuses_square_videos_and_switched_off_models_before_any_call(): void
    {
        Http::fake();

        foreach ([['aspectRatio' => '1:1'], ['model' => 'veo-3.0-generate-001']] as $overrides) {
            try {
                app(GoogleVideoProvider::class)->submit($this->request($overrides));
                $this->fail('Not refused.');
            } catch (VideoGenerationException) {
                $this->addToAssertionCount(1);
            }
        }

        Http::assertNothingSent();
    }

    public function test_a_busy_provider_is_asked_again_but_a_rejected_status_check_is_final(): void
    {
        Http::fake(['self-hosted.local/*' => Http::sequence()->push('busy', 503)->push('gone', 404)]);
        $request = $this->request(['pollUrlTemplate' => 'https://self-hosted.local/jobs/{job_id}']);

        foreach ([TransientVideoException::class, VideoGenerationException::class] as $expected) {
            try {
                app(CustomVideoProvider::class)->poll($request, 'ext-9', $this->sink());
                $this->fail('No exception.');
            } catch (VideoGenerationException $exception) {
                $this->assertSame($expected, $exception::class);
            }
        }
    }

    public function test_custom_provider_poll_reports_a_failed_status_without_an_error_field(): void
    {
        Http::fake(['self-hosted.local/jobs/ext-9' => Http::response(
            ['status' => 'FAILED', 'message' => 'out of GPU memory'],
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $result = app(CustomVideoProvider::class)->poll(
            $this->request(['pollUrlTemplate' => 'https://self-hosted.local/jobs/{job_id}']),
            'ext-9',
            $this->sink(),
        );

        $this->assertTrue($result->isFailed());
        $this->assertSame('out of GPU memory', $result->errorMessage);
    }

    public function test_custom_provider_submit_posts_to_the_base_url(): void
    {
        Http::fake(['self-hosted.local/*' => Http::response(['id' => 'ext-9'], 200)]);

        $result = app(CustomVideoProvider::class)->submit($this->request([
            'apiKey' => null,
            'baseUrl' => 'https://self-hosted.local/videos',
        ]));

        $this->assertSame('ext-9', $result->externalJobId);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://self-hosted.local/videos');
    }

    public function test_custom_provider_submit_requires_a_base_url(): void
    {
        Http::fake();

        $this->expectException(VideoGenerationException::class);
        $this->expectExceptionMessageMatches('/needs a Base URL/');

        app(CustomVideoProvider::class)->submit($this->request(['baseUrl' => null]));
    }

    public function test_custom_provider_poll_requires_a_poll_url_template(): void
    {
        Http::fake();

        $this->expectException(VideoGenerationException::class);
        $this->expectExceptionMessageMatches('/needs a Poll URL template/');

        app(CustomVideoProvider::class)->poll(
            $this->request(['pollUrlTemplate' => null]),
            'ext-9',
            $this->sink(),
        );
    }

    public function test_custom_provider_poll_accepts_a_direct_binary_response(): void
    {
        $video = random_bytes(1024);
        Http::fake(['self-hosted.local/jobs/ext-9' => Http::response($video, 200, ['Content-Type' => 'video/mp4'])]);

        $sink = $this->sink();
        $result = app(CustomVideoProvider::class)->poll(
            $this->request(['pollUrlTemplate' => 'https://self-hosted.local/jobs/{job_id}']),
            'ext-9',
            $sink,
        );

        $this->assertTrue($result->isCompleted());
        $this->assertSame(strlen($video), $result->videoSizeBytes);

        rewind($sink);
        $this->assertSame($video, stream_get_contents($sink));
    }

    public function test_custom_provider_poll_reports_pending_from_a_json_status_body(): void
    {
        Http::fake(['self-hosted.local/jobs/ext-9' => Http::response(
            ['status' => 'processing'],
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $result = app(CustomVideoProvider::class)->poll(
            $this->request(['pollUrlTemplate' => 'https://self-hosted.local/jobs/{job_id}']),
            'ext-9',
            $this->sink(),
        );

        $this->assertTrue($result->isPending());
    }

    public function test_custom_provider_poll_downloads_a_video_url_from_a_json_body(): void
    {
        $video = random_bytes(1024);
        Http::fake([
            'self-hosted.local/jobs/ext-9' => Http::response(
                ['status' => 'complete', 'video_url' => 'https://cdn.example/clip.mp4'],
                200,
                ['Content-Type' => 'application/json'],
            ),
            'cdn.example/clip.mp4' => Http::response($video, 200, ['Content-Type' => 'video/mp4']),
        ]);

        $sink = $this->sink();
        $result = app(CustomVideoProvider::class)->poll(
            $this->request(['pollUrlTemplate' => 'https://self-hosted.local/jobs/{job_id}']),
            'ext-9',
            $sink,
        );

        $this->assertTrue($result->isCompleted());
        $this->assertSame(strlen($video), $result->videoSizeBytes);

        rewind($sink);
        $this->assertSame($video, stream_get_contents($sink));
    }

    public function test_custom_provider_poll_reports_failure_from_a_json_error_body(): void
    {
        Http::fake(['self-hosted.local/jobs/ext-9' => Http::response(
            ['error' => ['message' => 'the source image was rejected']],
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $result = app(CustomVideoProvider::class)->poll(
            $this->request(['pollUrlTemplate' => 'https://self-hosted.local/jobs/{job_id}']),
            'ext-9',
            $this->sink(),
        );

        $this->assertTrue($result->isFailed());
        $this->assertStringContainsString('rejected', (string) $result->errorMessage);
    }

    public function test_resolver_maps_formats_to_adapters(): void
    {
        $resolver = app(VideoProviderResolver::class);

        $this->assertInstanceOf(GoogleVideoProvider::class, $resolver->byFormat('google'));
        $this->assertInstanceOf(StabilityVideoProvider::class, $resolver->byFormat('stability'));
        $this->assertInstanceOf(CustomVideoProvider::class, $resolver->byFormat('custom'));
        $this->assertFalse($resolver->supports('runway'));

        $this->expectException(VideoGenerationException::class);
        $resolver->byFormat('runway');
    }

    public function test_every_adapter_supports_image_to_video_and_google_has_no_square(): void
    {
        $resolver = app(VideoProviderResolver::class);

        $this->assertEqualsCanonicalizing(
            ['google', 'custom', 'stability'],
            $resolver->formatsSupporting(VideoGenerationRequest::OP_IMAGE_TO_VIDEO),
        );
        $this->assertSame(['16:9', '9:16'], $resolver->byFormat('google')->aspectRatios());
        $this->assertSame(['16:9', '1:1', '9:16'], $resolver->byFormat('custom')->aspectRatios());
    }

    public function test_video_poll_result_named_constructors(): void
    {
        $this->assertTrue(VideoPollResult::pending()->isPending());
        $this->assertTrue(VideoPollResult::completed('video/mp4', 10)->isCompleted());
        $this->assertTrue(VideoPollResult::failed('nope')->isFailed());
    }
}
