<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The page nginx shows to browsers while a new version starts (owner request 2026-11-07), instead of a bare 500.
 */
class UpdatingPageTest extends TestCase
{
    public function test_nginx_hands_browsers_the_updating_page_and_everything_else_a_plain_503(): void
    {
        $template = (string) file_get_contents(base_path('nginx.template.conf'));

        $this->assertStringContainsString('error_page 500 502 503 504 @updating;', $template);
        $this->assertStringContainsString('fastcgi_intercept_errors on;', $template);
        $this->assertStringContainsString('rewrite ^ /updating.html break;', $template);
        // Not a browser (API client, webhook): no HTML, just the status.
        $this->assertMatchesRegularExpression('/if \(\$http_accept !~\* "text\/html"\) \{\s*return 503;/', $template);
        $this->assertStringContainsString('Cache-Control "no-store"', $template);
    }

    /**
     * A location that lets nginx catch the app's errors names its own 5xx pages. Without them it inherits the server's
     * "error_page 404 /index.php", and a 404 the app sent (the StorX store and reseller APIs' JSON "not found") came
     * back as nginx's own HTML page (staging, 2026-12-29).
     */
    public function test_nginx_never_catches_a_404_the_app_sent(): void
    {
        $template = (string) preg_replace('/#[^\n]*/', '', (string) file_get_contents(base_path('nginx.template.conf')));

        // Each location block; "$!{nginx}" inside one is the only nested brace.
        preg_match_all('/^\s*location [^{\n]*\{(?:[^{}]|\{[^{}]*\})*\}/m', $template, $blocks);
        $catching = array_values(array_filter($blocks[0], fn (string $block): bool => str_contains($block, 'fastcgi_intercept_errors on;')));

        $this->assertCount(2, $catching, 'The /index.php and the media upload locations.');
        foreach ($catching as $block) {
            $this->assertStringContainsString('error_page 500 502 503 504 @updating;', $block);
            $this->assertDoesNotMatchRegularExpression('/error_page[^;]*\b404\b/', $block);
        }
    }

    public function test_the_updating_page_stands_alone_and_speaks_both_languages(): void
    {
        $html = (string) file_get_contents(public_path('updating.html'));

        $this->assertStringContainsString('সার্ভার আপডেট হচ্ছে', $html);
        $this->assertStringContainsString('We are updating the server', $html);
        // Nothing fetched from outside: the app behind it may be down.
        $this->assertDoesNotMatchRegularExpression('/(src|href)=["\']https?:/i', $html);
        $this->assertDoesNotMatchRegularExpression('/url\(\s*["\']?https?:/i', $html);
        $this->assertStringContainsString("font: 16px/1.6 \"Anek Bangla\"", $html);
        foreach (['bengali', 'latin-ext', 'latin'] as $part) {
            $this->assertFileExists(public_path("fonts/anek-bangla/anek-bangla-{$part}-wght-normal.woff2"));
            $this->assertStringContainsString("/fonts/anek-bangla/anek-bangla-{$part}-wght-normal.woff2", $html);
        }
        // Watches for 5 minutes and returns the visitor to the page they were on once the real answer comes back.
        $this->assertStringContainsString('MAX_SECONDS = 300', $html);
        $this->assertStringContainsString('data-updating-page', $html);
        $this->assertStringContainsString('window.location.replace(window.location.href)', $html);
        $this->assertStringContainsString('prefers-reduced-motion', $html);
        $this->assertStringContainsString('noindex', $html);
    }

    public function test_the_health_check_file_is_still_a_plain_ok(): void
    {
        $this->assertSame("OK\n", file_get_contents(public_path('health.html')));
    }
}
