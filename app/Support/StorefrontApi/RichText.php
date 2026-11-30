<?php

namespace App\Support\StorefrontApi;

use Filament\Forms\Components\RichEditor\RichContentRenderer;

/**
 * Admin-written content (product descriptions, pages) comes either as rich
 * HTML or as plain paragraphs. The Blade storefront renders HTML through
 * Filament's sanitising RichContentRenderer and escapes plain text; this does
 * exactly the same so the Next.js site can inject the result safely. A text is
 * HTML only when it holds a real tag, so a plain text with a "<" in it
 * ("transfer <15ms") stays plain text.
 */
final class RichText
{
    public static function html(?string $content): string
    {
        $content = trim((string) $content);

        if ($content === '') {
            return '';
        }

        if (self::isHtml($content)) {
            return (string) RichContentRenderer::make($content)->toHtml();
        }

        return collect(preg_split("/\r\n|\n|\r/", $content))
            ->map(fn (string $paragraph): string => trim($paragraph))
            ->filter()
            ->map(fn (string $paragraph): string => '<p>'.e($paragraph).'</p>')
            ->implode("\n");
    }

    /**
     * The same content as plain text, on one line.
     *
     * A text is HTML only when it holds a real tag. "Transfer <15ms", "THD <3%" and "a < b" are plain text (very common
     * in a solar product's description) and are kept whole: PHP's strip_tags() would take "<15ms ..." for a tag and cut
     * the text off there. In HTML the tags go first and the entities are decoded after, so an escaped "&lt;15ms" survives.
     */
    public static function text(?string $content): string
    {
        $content = (string) $content;

        if (self::isHtml($content)) {
            // A paragraph, list item or line break ends a word: "<p>A</p><p>B</p>" reads "A B", not "AB".
            $content = preg_replace('/<\/(?:p|div|li|h[1-6]|tr|ul|ol|blockquote)>|<br\s*\/?>/i', ' ', $content) ?? $content;
            $content = html_entity_decode(preg_replace(self::TAG, '', $content) ?? $content);
        }

        return trim(preg_replace('/\s+/', ' ', $content) ?? '');
    }

    /** An opening, closing or self-closing tag ("<p>", "</strong>", "<br/>", "<a href=...>") or a comment. */
    private const TAG = '/<\/?[a-z][a-z0-9-]*(?:\s[^<>]*)?\/?>|<!--.*?-->/is';

    private static function isHtml(string $content): bool
    {
        return preg_match(self::TAG, $content) === 1;
    }
}
