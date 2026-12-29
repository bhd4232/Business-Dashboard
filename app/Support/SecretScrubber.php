<?php

namespace App\Support;

/**
 * Takes tokens and keys out of a text before it reaches a screen, a log or the database. Some APIs (Meta's
 * Marketing API among them) take the token in the URL, and a network error message carries that whole URL.
 */
final class SecretScrubber
{
    private const PARAMETERS = 'access_token|appsecret_proof|app_secret|client_secret|input_token|fb_exchange_token|api_key|apikey|secret_key';

    /** @param  array<int, mixed>  $known  values that must disappear wherever they are, such as the token just used */
    public static function scrub(string $text, array $known = []): string
    {
        foreach ($known as $secret) {
            if (is_string($secret) && strlen($secret) >= 4) {
                $text = str_replace([$secret, rawurlencode($secret)], '[redacted]', $text);
            }
        }

        return preg_replace([
            '/((?:'.self::PARAMETERS.')=)[^&\s"\'<>)]+/i',
            '/("(?:'.self::PARAMETERS.')"\s*:\s*")[^"]*(")/i',
            '/\bBearer\s+[A-Za-z0-9._~+\/=-]+/',
            '/\bEAA[A-Za-z0-9_-]{20,}/',
        ], ['$1[redacted]', '$1[redacted]$2', 'Bearer [redacted]', '[redacted]'], $text) ?? $text;
    }
}
