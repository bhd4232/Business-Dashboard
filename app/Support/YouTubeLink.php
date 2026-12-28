<?php

namespace App\Support;

/**
 * The player address of a YouTube video, from the link an admin pastes. Only YouTube's own hosts and a well-formed
 * video id are accepted, so nothing else can be put into a page's frame.
 */
class YouTubeLink
{
    public static function embedUrl(?string $link): ?string
    {
        $id = self::id($link);

        return $id === null ? null : 'https://www.youtube-nocookie.com/embed/'.$id.'?rel=0';
    }

    public static function id(?string $link): ?string
    {
        $link = trim((string) $link);
        $parts = $link === '' ? false : parse_url($link);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = preg_replace('/^(www\.|m\.)/', '', strtolower($parts['host'] ?? ''));
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);

        $id = match (true) {
            $host === 'youtu.be' => $path,
            $host !== 'youtube.com' => null,
            $path === 'watch' => $query['v'] ?? null,
            str_starts_with($path, 'shorts/'), str_starts_with($path, 'embed/'), str_starts_with($path, 'live/') => explode('/', $path)[1] ?? null,
            default => null,
        };

        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1 ? $id : null;
    }
}
