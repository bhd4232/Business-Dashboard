<?php

namespace Tests\Concerns;

/**
 * Checks for docs/info-icon-instructions-plan.md: an instruction text sits in an
 * ⓘ tooltip and is no longer printed as a visible line.
 *
 * Plain string searches only (no `<[^>]*>` pattern), so a 600 KB admin page is checked quickly.
 */
trait AssertsInfoTips
{
    protected function assertTextIsInInfoTip(string $html, string $text): void
    {
        $escaped = e($text);

        $this->assertContains(
            true,
            array_map(
                fn (string $tip): bool => str_contains($tip, $text),
                $this->tooltipTexts($html),
            ),
            "The text is not inside an ⓘ tooltip: {$text}",
        );

        $offset = 0;

        while (($position = strpos($html, $escaped, $offset)) !== false) {
            $before = rtrim(substr($html, max(0, $position - 120), min(120, $position)));

            $this->assertFalse(
                str_ends_with($before, '>') && ! str_ends_with($before, '<span class="fi-sr-only">'),
                "The text is still printed as a visible line: {$text}",
            );

            $offset = $position + 1;
        }
    }

    /**
     * The texts of every `x-tooltip="{ content: '…'` in the page, decoded back
     * to plain text (JavaScript escapes such as \/ and \u003C, HTML entities).
     *
     * @return list<string>
     */
    private function tooltipTexts(string $html): array
    {
        preg_match_all('/x-tooltip="\{\s*content: \'((?:[^\'\\\\]|\\\\.)*)\'/', $html, $matches);

        return array_map(function (string $raw): string {
            $json = json_decode('"'.str_replace(['\\\'', '"'], ["'", '\\"'], $raw).'"');

            return html_entity_decode(is_string($json) ? $json : stripcslashes($raw), ENT_QUOTES);
        }, $matches[1]);
    }
}
