<?php

namespace App\Support;

use App\Models\GeneratedImage;
use App\Models\GeneratedVideo;

/**
 * Files of AI generations a reviewer has not cleared (pending or rejected).
 * Every output is registered in the company's Media Hub, so each picker and
 * reuse path asks here before it offers or accepts one.
 */
class UnclearedAiMedia
{
    /** @return list<string> */
    public static function paths(int $companyId): array
    {
        $images = GeneratedImage::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereIn('review_status', [GeneratedImage::REVIEW_PENDING, GeneratedImage::REVIEW_REJECTED])
            ->pluck('output_paths')
            ->flatten();

        $videos = GeneratedVideo::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereIn('review_status', [GeneratedVideo::REVIEW_PENDING, GeneratedVideo::REVIEW_REJECTED])
            ->pluck('video_path');

        return $images->merge($videos)->filter()->values()->all();
    }
}
