<?php

namespace App\Support;

/**
 * The lowest memory limit a command line process or an off-site upload may run with.
 *
 * The server's PHP allows 128 MB and this app takes about 100 MB just to boot, so loading the
 * Cloudflare R2 (AWS SDK) library ran out of memory and every off-site upload died
 * (2026-12-23). `artisan` calls this first, so every command and scheduled task gets it.
 */
class MemoryLimit
{
    public const MINIMUM = '512M';

    /** Raises the limit to $limit when it is lower. Never lowers it, and leaves "no limit" alone. */
    public static function atLeast(string $limit = self::MINIMUM): void
    {
        $current = (string) ini_get('memory_limit');

        if ($current !== '-1' && ini_parse_quantity($current) < ini_parse_quantity($limit)) {
            ini_set('memory_limit', $limit);
        }
    }
}
