<?php

namespace App\Services\VideoGeneration\Providers;

use App\Models\GeneratedVideo;
use App\Services\VideoGeneration\VideoGenerationException;
use App\Services\VideoGeneration\VideoGenerationRequest;
use App\Services\VideoGeneration\VideoPollResult;
use App\Services\VideoGeneration\VideoSubmissionResult;
use App\Support\AiModelCatalog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Google Gemini Omni through the Interactions API: one starting picture plus a
 * motion prompt becomes a short clip.
 *
 * The request asks to run in the background, so the queue worker is free while
 * the clip renders. A model that does not allow that (HTTP 400) is asked again
 * and answers within the same request. The clip is delivered as a Files API
 * file that is streamed into the sink and then deleted from Google; an inline
 * (base64) answer is taken as it is.
 *
 * Job ids stored on the row: `interaction:{id}` (still rendering), or
 * `file:files/{id}` (rendered, to be downloaded).
 */
class GoogleVideoProvider extends AbstractVideoProvider
{
    public const DEFAULT_MODEL = 'gemini-omni-1.2-flash';

    public const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    private const API_REVISION = '2026-05-20';

    private const DEFAULT_PROMPT = 'Animate this picture with gentle, natural camera movement.';

    /** Interaction statuses after which no video will come. */
    private const DEAD = ['failed', 'cancelled', 'incomplete', 'budget_exceeded'];

    /** The clip may be rendered while the request waits. */
    protected int $submitTimeoutSeconds = 540;

    protected int $pollTimeoutSeconds = 180;

    protected function providerName(): string
    {
        return 'Google Gemini';
    }

    public function aspectRatios(): array
    {
        return ['16:9', '9:16'];
    }

    public function submit(VideoGenerationRequest $request): VideoSubmissionResult
    {
        $this->assertOperationSupported($request);

        if (blank($request->apiKey)) {
            throw new VideoGenerationException(__(':provider needs an API key on the provider profile.', ['provider' => $this->providerName()]));
        }

        if (! in_array($request->aspectRatio, $this->aspectRatios(), true)) {
            throw new VideoGenerationException(__('Google Gemini makes only landscape (16:9) or story (9:16) videos. Choose one of those aspect ratios.'));
        }

        $base = $this->base($request);
        $model = preg_replace('#^models/#', '', trim((string) $request->model) ?: self::DEFAULT_MODEL);

        if (parse_url($base, PHP_URL_HOST) === 'generativelanguage.googleapis.com' && AiModelCatalog::isRetired($model)) {
            throw new VideoGenerationException((string) AiModelCatalog::message($model));
        }

        $payload = $this->payload($request, $model);
        $response = $this->attempt(fn () => $this->api($request, $this->submitTimeoutSeconds)->post("{$base}/interactions", $payload));

        if ($response->status() === 400) {
            // Not every model renders in the background; ask again and wait for the answer.
            $response = $this->send(fn () => $this->api($request, $this->submitTimeoutSeconds)
                ->post("{$base}/interactions", [...$payload, 'background' => false]));
        }

        if ($response->failed()) {
            throw new VideoGenerationException(
                __(':provider rejected the request (HTTP :status): :error', ['provider' => $this->providerName(), 'status' => $response->status(), 'error' => $this->summarize($response)])
            );
        }

        $id = (string) $response->json('id', '');
        $status = (string) $response->json('status', '');
        $video = $this->videoPart($response);

        if ($video !== null) {
            return $this->finished($request, $video, $id);
        }

        if ($id !== '' && $status !== 'completed' && ! in_array($status, self::DEAD, true)) {
            return new VideoSubmissionResult(externalJobId: "interaction:{$id}", meta: ['provider' => 'google', 'model' => $model]);
        }

        throw new VideoGenerationException($this->noVideoMessage($response));
    }

    public function poll(VideoGenerationRequest $request, string $externalJobId, mixed $sink): VideoPollResult
    {
        if (str_starts_with($externalJobId, 'file:')) {
            return $this->download($request, substr($externalJobId, 5), $sink);
        }

        $interaction = 'interactions/'.rawurlencode(str_replace('interaction:', '', $externalJobId));
        $response = $this->attempt(fn () => $this->api($request, 60)->get("{$this->base($request)}/{$interaction}"));

        if ($response->failed()) {
            throw $this->pollFailure($response);
        }

        $video = $this->videoPart($response);
        $status = (string) $response->json('status', '');

        if (in_array($status, self::DEAD, true) || ($video === null && $status === 'completed')) {
            return VideoPollResult::failed($this->noVideoMessage($response));
        }

        if ($video === null) {
            return VideoPollResult::pending(['provider' => 'google']);
        }

        $file = $this->fileName((string) ($video['uri'] ?? ''));

        if ($file !== null) {
            return $this->download($request, $file, $sink, $interaction);
        }

        $bytes = $this->decode($video['data'] ?? null);

        if ($bytes === null) {
            return VideoPollResult::failed($this->noVideoMessage($response));
        }

        fwrite($sink, $bytes);
        $this->discard($request, [$interaction]);

        return VideoPollResult::completed((string) ($video['mime_type'] ?? 'video/mp4'), strlen($bytes), meta: ['provider' => 'google']);
    }

    /** @return array<string, mixed> */
    protected function payload(VideoGenerationRequest $request, string $model): array
    {
        $seconds = GeneratedVideo::DURATION_PRESETS[$request->durationPreset]['seconds']
            ?? GeneratedVideo::DURATION_PRESETS[GeneratedVideo::DEFAULT_DURATION_PRESET]['seconds'];

        return [
            'model' => $model,
            'input' => [
                ['type' => 'image', 'mime_type' => $this->imageType($request->sourceImage), 'data' => base64_encode($request->sourceImage)],
                ['type' => 'text', 'text' => trim($request->prompt) !== '' ? $request->prompt : self::DEFAULT_PROMPT],
            ],
            'response_format' => [
                'type' => 'video',
                'aspect_ratio' => $request->aspectRatio,
                'resolution' => '720p',
                'duration' => "{$seconds}s",
                'delivery' => 'uri',
            ],
            'generation_config' => ['video_config' => ['task' => 'image_to_video']],
            'background' => true,
            // Required for a file delivery; the job deletes the stored copy after downloading it.
            'store' => true,
        ];
    }

    /**
     * The clip is already in the submit answer.
     *
     * @param  array<string, mixed>  $video
     */
    protected function finished(VideoGenerationRequest $request, array $video, string $interactionId): VideoSubmissionResult
    {
        $file = $this->fileName((string) ($video['uri'] ?? ''));

        if ($file !== null) {
            return new VideoSubmissionResult(externalJobId: "file:{$file}", meta: ['provider' => 'google']);
        }

        $bytes = $this->decode($video['data'] ?? null);

        if ($bytes === null) {
            throw new VideoGenerationException(__(':provider returned a video without any data.', ['provider' => $this->providerName()]));
        }

        if ($interactionId !== '') {
            $this->discard($request, ['interactions/'.rawurlencode($interactionId)]);
        }

        return new VideoSubmissionResult(
            externalJobId: 'inline',
            meta: ['provider' => 'google'],
            inlineVideo: $bytes,
            inlineMimeType: (string) ($video['mime_type'] ?? 'video/mp4'),
        );
    }

    /** @param  resource  $sink */
    protected function download(VideoGenerationRequest $request, string $file, mixed $sink, ?string $interaction = null): VideoPollResult
    {
        $base = $this->base($request);
        $status = $this->attempt(fn () => $this->api($request, 60)->get("{$base}/{$file}"));

        if ($status->failed()) {
            throw $this->pollFailure($status);
        }

        if ($status->json('state') === 'PROCESSING') {
            return VideoPollResult::pending(['provider' => 'google']);
        }

        if ($status->json('state') === 'FAILED') {
            return VideoPollResult::failed("{$this->providerName()} could not finish the video file.");
        }

        $response = $this->attempt(fn () => Http::withHeaders(['x-goog-api-key' => (string) $request->apiKey])
            ->timeout($this->pollTimeoutSeconds)
            ->sink($sink)
            ->get("{$base}/{$file}:download", ['alt' => 'media']));

        if ($response->failed()) {
            throw $this->pollFailure($response, $sink);
        }

        $bytes = $this->streamToSink($response, $sink);

        if ($bytes === 0) {
            return VideoPollResult::failed("{$this->providerName()} returned an empty video.");
        }

        $this->discard($request, array_filter([$file, $interaction]));

        return VideoPollResult::completed('video/mp4', $bytes, meta: ['provider' => 'google']);
    }

    /**
     * Removes the stored interaction and file from Google once the clip is
     * here. Best effort: Google removes them by itself after a while.
     *
     * @param  array<int, string>  $names
     */
    protected function discard(VideoGenerationRequest $request, array $names): void
    {
        foreach ($names as $name) {
            rescue(fn () => $this->api($request, 15)->delete("{$this->base($request)}/{$name}"), report: false);
        }
    }

    protected function api(VideoGenerationRequest $request, int $timeout): PendingRequest
    {
        return Http::withHeaders([
            'x-goog-api-key' => (string) $request->apiKey,
            'Api-Revision' => self::API_REVISION,
        ])->timeout($timeout)->acceptJson();
    }

    /** The profile's Base URL may name the API root, with or without a trailing resource. */
    protected function base(VideoGenerationRequest $request): string
    {
        return preg_replace('#/(interactions|models)$#', '', $request->endpoint(self::BASE_URL));
    }

    /** @return array<string, mixed>|null the first video in the model's output */
    protected function videoPart(Response $response): ?array
    {
        return collect($this->outputParts($response))->firstWhere('type', 'video');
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

    /** The model (or the API) usually says in words why there is no video. */
    protected function noVideoMessage(Response $response): string
    {
        $said = collect($this->outputParts($response))->where('type', 'text')->pluck('text')->implode(' ')
            ?: (string) $response->json('error.message', '');
        $said = str($said)->squish()->limit(300)->toString();

        return __(':provider made no video.', ['provider' => $this->providerName()]).($said !== '' ? ' '.__('It said: :text', ['text' => $said]) : '');
    }

    /** "files/abc" out of a file URI such as `…/v1beta/files/abc:download?alt=media`. */
    protected function fileName(string $uri): ?string
    {
        return preg_match('#(?:^|/)(files/[A-Za-z0-9_-]+)#', $uri, $match) === 1 ? $match[1] : null;
    }

    protected function decode(mixed $data): ?string
    {
        $bytes = is_string($data) && $data !== '' ? base64_decode($data, true) : false;

        return $bytes === false || $bytes === '' ? null : $bytes;
    }

    protected function imageType(string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);

        return is_array($info) ? $info['mime'] : 'image/png';
    }
}
