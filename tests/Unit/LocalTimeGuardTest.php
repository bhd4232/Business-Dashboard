<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Keeps the owner rule of 2026-12-17: one configured timezone (App\Support\LocalTime) and the local date style
 * everywhere. A screen must not fall back to a company's own timezone or to UTC, and must not print the US
 * "Dec 17, 2026" style.
 */
class LocalTimeGuardTest extends TestCase
{
    /** Files allowed to name these patterns, with the reason. */
    private const ALLOWED = [
        // Reads dates people typed or imported in many styles; it prints none of them.
        'app/Services/Investment/InvestorImportService.php',
    ];

    private const FORBIDDEN = [
        '/->timezone\s*\?:/' => 'a company\'s own timezone with a fallback (use LocalTime::zone())',
        "/config\\('app\\.timezone',\\s*'UTC'\\)/" => 'a UTC fallback for the app timezone (use LocalTime::zone())',
        "/['\"]M [jd], Y/" => 'the US month-first date style (use LocalTime::date() or the configured format)',
    ];

    public function test_no_screen_or_service_falls_back_to_another_timezone_or_the_us_date_style(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        foreach (['app', 'resources/views'] as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $relative = substr($file->getPathname(), strlen($root) + 1);

                if (! str_ends_with($relative, '.php') || in_array($relative, self::ALLOWED, true)) {
                    continue;
                }

                foreach (file($file->getPathname()) as $number => $line) {
                    foreach (self::FORBIDDEN as $pattern => $why) {
                        if (preg_match($pattern, $line)) {
                            $found[] = $relative.':'.($number + 1).' — '.$why;
                        }
                    }
                }
            }
        }

        $this->assertSame([], $found, "One timezone and the local date style only:\n".implode("\n", $found));
    }
}
