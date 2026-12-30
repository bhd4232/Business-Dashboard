<?php

namespace App\Services\VideoGeneration;

/**
 * What a provider adapter returns from submit(): the provider's own async job
 * id (stored on `generated_videos.external_job_id` and used to poll it) plus
 * a small metadata array for `generated_videos.provider_response`. A provider
 * that answers with the finished clip at once (inside the same response) hands
 * it over in `inlineVideo`, and the job stores it without polling.
 */
final class VideoSubmissionResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $externalJobId,
        public readonly array $meta = [],
        public readonly ?string $inlineVideo = null,
        public readonly ?string $inlineMimeType = null,
    ) {}
}
