<?php

namespace App\Support\RichText;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use Throwable;

/**
 * The three ways a description is shown and edited (owner request 2026-11-28): the visual editor, its HTML and its
 * Markdown. What is stored is always the editor's HTML; this class only turns the other two into it and back.
 *
 * - An uploaded or pasted `.html` page is reduced to its body, and everything the editor does not know (scripts,
 *   styles, forms, event handlers) is dropped by the editor's own sanitiser.
 * - Markdown is read as GitHub-flavoured Markdown (tables, strike-through, task lists) and then goes through the same
 *   sanitiser, so Markdown can never carry a script into a description.
 * - HTML to Markdown covers what the editor can make (paragraphs, headings, bold, italic, links, images, lists,
 *   quotes, code, tables, rules). Underline, sub- and superscript have no Markdown form and stay as HTML tags, which
 *   Markdown allows.
 */
final class DescriptionFormats
{
    /** File extensions the upload accepts, and which of them are Markdown. */
    public const MARKDOWN_EXTENSIONS = ['md', 'markdown', 'mdown', 'txt'];

    public const HTML_EXTENSIONS = ['html', 'htm'];

    /** @return list<string> */
    public static function extensions(): array
    {
        return [...self::MARKDOWN_EXTENSIONS, ...self::HTML_EXTENSIONS];
    }

    /** The HTML a description holds, from a file's text and its extension (".html" or ".md"). */
    public static function fromFile(string $contents, string $extension): string
    {
        $contents = self::stripByteOrderMark($contents);

        return in_array(strtolower($extension), self::HTML_EXTENSIONS, true)
            ? self::cleanHtml($contents)
            : self::markdownToHtml($contents);
    }

    /** Which source tab a file belongs on: "html" or "markdown". */
    public static function formatOfFile(string $extension): string
    {
        return in_array(strtolower($extension), self::HTML_EXTENSIONS, true) ? 'html' : 'markdown';
    }

    /** HTML typed or uploaded: the body only, then the editor's sanitiser. Empty text stays empty. */
    public static function cleanHtml(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        if (preg_match('/<body\b[^>]*>(.*)<\/body\s*>/is', $html, $match) === 1) {
            $html = $match[1];
        }

        // A page's head, scripts, styles and comments are never description text.
        $html = preg_replace(['/<!--.*?-->/s', '#<(script|style|head|title)\b.*?</\1\s*>#is'], '', $html) ?? $html;

        return self::sanitize($html);
    }

    public static function markdownToHtml(?string $markdown): string
    {
        $markdown = trim(str_replace(["\r\n", "\r"], "\n", (string) $markdown));

        if ($markdown === '') {
            return '';
        }

        // A script or style block is never description text, and is dropped rather than shown as escaped text.
        $markdown = preg_replace('#<(script|style)\b.*?</\1\s*>#is', '', $markdown) ?? $markdown;

        $environment = new Environment(['html_input' => 'allow', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        return self::sanitize(trim((string) (new MarkdownConverter($environment))->convert($markdown)));
    }

    /** The HTML of what the editor holds (its document while the form is open, or the stored HTML). */
    public static function htmlOf(mixed $state): string
    {
        if (blank($state)) {
            return '';
        }

        try {
            return trim((string) RichContentRenderer::make($state)->toHtml());
        } catch (Throwable) {
            return is_string($state) ? trim($state) : '';
        }
    }

    public static function htmlToMarkdown(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="zz-root">'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = (new DOMXPath($document))->query('//*[@id="zz-root"]')->item(0);

        if (! $root instanceof DOMElement) {
            return trim(strip_tags($html));
        }

        $markdown = self::blocks($root);

        return trim(preg_replace("/\n{3,}/", "\n\n", $markdown) ?? $markdown);
    }

    private static function sanitize(string $html): string
    {
        if ($html === '') {
            return '';
        }

        try {
            return trim((string) RichContentRenderer::make($html)->toHtml());
        } catch (Throwable) {
            return '<p>'.e(trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? '')).'</p>';
        }
    }

    /** A file's text without the invisible mark some editors put in front of it. */
    public static function stripByteOrderMark(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    /** The block-level children of a node, as Markdown separated by blank lines. */
    private static function blocks(DOMNode $parent, string $indent = ''): string
    {
        $out = [];
        $inline = '';

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && self::isBlock($node)) {
                if (trim($inline) !== '') {
                    $out[] = $indent.trim($inline);
                }
                $inline = '';

                $block = self::block($node, $indent);

                if ($block !== '') {
                    $out[] = $block;
                }

                continue;
            }

            $inline .= self::inline($node);
        }

        if (trim($inline) !== '') {
            $out[] = $indent.trim($inline);
        }

        return implode("\n\n", $out);
    }

    private static function isBlock(DOMElement $element): bool
    {
        return in_array($element->tagName, ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'pre', 'hr', 'table'], true);
    }

    private static function block(DOMElement $element, string $indent): string
    {
        switch ($element->tagName) {
            case 'p':
                return $indent.trim(self::inlineChildren($element));
            case 'div':
                return self::blocks($element, $indent);
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                return $indent.str_repeat('#', (int) $element->tagName[1]).' '.trim(self::inlineChildren($element));
            case 'ul':
            case 'ol':
                return self::lines(self::list($element, $indent));
            case 'blockquote':
                $inner = self::blocks($element);

                return implode("\n", array_map(fn (string $line): string => $indent.'> '.$line, explode("\n", $inner)));
            case 'pre':
                $code = rtrim($element->textContent, "\n");

                return $indent."```\n".$code."\n".$indent.'```';
            case 'hr':
                return $indent.'---';
            case 'table':
                return self::table($element, $indent);
        }

        return '';
    }

    /** @param  list<string>  $lines */
    private static function lines(array $lines): string
    {
        return implode("\n", $lines);
    }

    /** @return list<string> */
    private static function list(DOMElement $list, string $indent): array
    {
        $lines = [];
        $number = 1;

        foreach ($list->childNodes as $item) {
            if (! $item instanceof DOMElement || $item->tagName !== 'li') {
                continue;
            }

            $marker = $list->tagName === 'ol' ? ($number++).'. ' : '- ';
            $text = '';
            $nested = [];

            foreach ($item->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->tagName, ['ul', 'ol'], true)) {
                    $nested = [...$nested, ...self::list($child, $indent.'  ')];

                    continue;
                }

                if ($child instanceof DOMElement && $child->tagName === 'p') {
                    $text .= ($text === '' ? '' : ' ').trim(self::inlineChildren($child));

                    continue;
                }

                $text .= self::inline($child);
            }

            $lines[] = $indent.$marker.trim($text);
            $lines = [...$lines, ...$nested];
        }

        return $lines;
    }

    private static function table(DOMElement $table, string $indent): string
    {
        $rows = [];

        foreach ((new DOMXPath($table->ownerDocument))->query('.//tr', $table) as $row) {
            $cells = [];

            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->tagName, ['td', 'th'], true)) {
                    $cells[] = str_replace('|', '\\|', trim(preg_replace('/\s+/', ' ', self::inlineChildren($cell)) ?? ''));
                }
            }

            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        if ($rows === []) {
            return '';
        }

        $width = max(array_map('count', $rows));
        $line = fn (array $cells): string => $indent.'| '.implode(' | ', array_pad($cells, $width, '')).' |';
        $out = [$line($rows[0]), $indent.'| '.implode(' | ', array_fill(0, $width, '---')).' |'];

        foreach (array_slice($rows, 1) as $row) {
            $out[] = $line($row);
        }

        return implode("\n", $out);
    }

    private static function inlineChildren(DOMNode $parent): string
    {
        $text = '';

        foreach ($parent->childNodes as $child) {
            $text .= self::inline($child);
        }

        return $text;
    }

    private static function inline(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return preg_replace('/\s+/', ' ', $node->textContent) ?? '';
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $inner = self::inlineChildren($node);

        return match ($node->tagName) {
            'strong', 'b' => trim($inner) === '' ? '' : '**'.trim($inner).'**',
            'em', 'i' => trim($inner) === '' ? '' : '*'.trim($inner).'*',
            's', 'strike', 'del' => trim($inner) === '' ? '' : '~~'.trim($inner).'~~',
            'u', 'sub', 'sup' => '<'.$node->tagName.'>'.$inner.'</'.$node->tagName.'>',
            'code' => '`'.$node->textContent.'`',
            'br' => "  \n",
            'a' => $node->getAttribute('href') !== ''
                ? '['.trim($inner).']('.$node->getAttribute('href').')'
                : $inner,
            'img' => '!['.$node->getAttribute('alt').']('.$node->getAttribute('src').')',
            default => $inner,
        };
    }
}
