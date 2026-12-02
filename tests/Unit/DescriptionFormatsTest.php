<?php

namespace Tests\Unit;

use App\Support\RichText\DescriptionFormats;
use Tests\TestCase;

/**
 * The visual / HTML / Markdown views of a description (owner request 2026-11-28).
 */
class DescriptionFormatsTest extends TestCase
{
    public function test_markdown_becomes_html(): void
    {
        $html = DescriptionFormats::markdownToHtml("# Title\n\nSome **bold** and *italic* text with a [link](https://example.com).\n\n- one\n- two");

        $this->assertStringContainsString('<h1>Title</h1>', $html);
        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $this->assertStringContainsString('<em>italic</em>', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringContainsString('<li>one</li>', $html);
    }

    public function test_markdown_tables_and_strike_through_are_read(): void
    {
        $html = DescriptionFormats::markdownToHtml("| Size | Price |\n| --- | --- |\n| S | 100 |\n\n~~old~~");

        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('<td>100</td>', $html);
        $this->assertStringContainsString('<s>old</s>', $html);
    }

    public function test_a_script_in_markdown_or_html_never_reaches_a_description(): void
    {
        $fromMarkdown = DescriptionFormats::markdownToHtml("Hello\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))");
        $fromHtml = DescriptionFormats::cleanHtml('<p onclick="x()">Hello</p><script>alert(1)</script><img src=x onerror=alert(1)>');

        foreach ([$fromMarkdown, $fromHtml] as $html) {
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('alert(1)', $html);
            $this->assertStringNotContainsString('onclick', $html);
            $this->assertStringNotContainsString('onerror', $html);
            $this->assertStringNotContainsString('javascript:', $html);
        }

        $this->assertStringContainsString('Hello', $fromHtml);
    }

    public function test_a_whole_html_page_is_reduced_to_its_body(): void
    {
        $html = DescriptionFormats::cleanHtml("<!doctype html><html><head><title>Page</title><style>p{color:red}</style></head>\n<body><h2>Specs</h2><p>Waterproof.</p></body></html>");

        $this->assertStringContainsString('<h2>Specs</h2>', $html);
        $this->assertStringContainsString('<p>Waterproof.</p>', $html);
        $this->assertStringNotContainsString('Page', $html);
        $this->assertStringNotContainsString('color:red', $html);
        $this->assertStringNotContainsString('<html', $html);
    }

    public function test_a_file_is_read_by_its_extension_and_a_byte_order_mark_is_dropped(): void
    {
        $this->assertStringContainsString('<h1>Hi</h1>', DescriptionFormats::fromFile("\xEF\xBB\xBF# Hi", 'md'));
        $this->assertStringContainsString('<h1>Hi</h1>', DescriptionFormats::fromFile('<h1>Hi</h1>', 'HTML'));
        $this->assertSame('markdown', DescriptionFormats::formatOfFile('md'));
        $this->assertSame('markdown', DescriptionFormats::formatOfFile('markdown'));
        $this->assertSame('html', DescriptionFormats::formatOfFile('htm'));
    }

    public function test_empty_text_stays_empty(): void
    {
        $this->assertSame('', DescriptionFormats::markdownToHtml("  \n "));
        $this->assertSame('', DescriptionFormats::cleanHtml(null));
        $this->assertSame('', DescriptionFormats::htmlToMarkdown(''));
        $this->assertSame('', DescriptionFormats::htmlOf(null));
    }

    public function test_html_becomes_markdown(): void
    {
        $markdown = DescriptionFormats::htmlToMarkdown(
            '<h2>Specs</h2><p>A <strong>strong</strong> and <em>soft</em> case, see <a href="https://example.com/x">this</a>.</p>'
            .'<ul><li>Waterproof</li><li>Light<ul><li>120 g</li></ul></li></ul><ol><li>First</li><li>Second</li></ol>'
            .'<blockquote><p>Quoted</p></blockquote><pre><code>npm run build</code></pre><hr><p><s>old</s> <u>under</u></p>'
        );

        $this->assertStringContainsString('## Specs', $markdown);
        $this->assertStringContainsString('A **strong** and *soft* case, see [this](https://example.com/x).', $markdown);
        $this->assertStringContainsString("- Waterproof\n- Light\n  - 120 g", $markdown);
        $this->assertStringContainsString("1. First\n2. Second", $markdown);
        $this->assertStringContainsString('> Quoted', $markdown);
        $this->assertStringContainsString("```\nnpm run build\n```", $markdown);
        $this->assertStringContainsString('---', $markdown);
        $this->assertStringContainsString('~~old~~ <u>under</u>', $markdown);
    }

    public function test_a_table_and_an_image_become_markdown(): void
    {
        $markdown = DescriptionFormats::htmlToMarkdown('<table><tr><th>Size</th><th>Price</th></tr><tr><td>S</td><td>100</td></tr></table><p><img src="https://example.com/a.jpg" alt="Front"></p>');

        $this->assertStringContainsString("| Size | Price |\n| --- | --- |\n| S | 100 |", $markdown);
        $this->assertStringContainsString('![Front](https://example.com/a.jpg)', $markdown);
    }

    public function test_markdown_and_html_survive_a_round_trip(): void
    {
        $source = "## Features\n\n- **Fast** charging\n- Two *colours*\n\nSee [the guide](https://example.com/guide).";

        $again = DescriptionFormats::htmlToMarkdown(DescriptionFormats::markdownToHtml($source));

        $this->assertSame($source, $again);
    }
}
