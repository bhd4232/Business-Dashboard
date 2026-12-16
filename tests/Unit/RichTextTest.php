<?php

namespace Tests\Unit;

use App\Support\StorefrontApi\RichText;
use Tests\TestCase;

/**
 * Found by running the old website and the new one side by side (Noor Solar move, step 8): a product description that
 * says "ultra-fast <15ms UPS transfer" was cut off at "<15ms" in the plain-text version, because strip_tags() takes
 * "<15ms ..." for a tag. Such a "<" is everywhere in a solar product's text ("<3% THD", "<15ms").
 */
class RichTextTest extends TestCase
{
    public function test_a_plain_text_with_a_less_than_sign_is_kept_whole(): void
    {
        $text = "Fast: <15ms UPS transfer.\n\nTHD <3% at rated load.";

        $this->assertSame('Fast: <15ms UPS transfer. THD <3% at rated load.', RichText::text($text));
        $this->assertSame("<p>Fast: &lt;15ms UPS transfer.</p>\n<p>THD &lt;3% at rated load.</p>", RichText::html($text));
    }

    public function test_a_less_than_sign_with_a_space_or_a_greater_than_sign_is_plain_text_too(): void
    {
        $this->assertSame('Delay < 15 ms and > 5 ms', RichText::text('Delay < 15 ms and > 5 ms'));
        $this->assertSame('<p>Delay &lt; 15 ms and &gt; 5 ms</p>', RichText::html('Delay < 15 ms and > 5 ms'));
        $this->assertSame('R&D and Q&A', RichText::text('R&D and Q&A'));
    }

    public function test_html_loses_its_tags_and_keeps_an_escaped_less_than_sign(): void
    {
        $this->assertSame('Hello world', RichText::text('<p>Hello <strong>world</strong></p>'));
        $this->assertSame('Transfer <15ms always', RichText::text('<p>Transfer &lt;15ms always</p>'));
        $this->assertSame('<p>Transfer &lt;15ms always</p>', RichText::html('<p>Transfer &lt;15ms always</p>'));
    }

    public function test_a_paragraph_or_a_line_break_ends_a_word(): void
    {
        $this->assertSame('First Second Third', RichText::text('<p>First</p><p>Second<br>Third</p>'));
        $this->assertSame('Use the bold option', RichText::text('Use the <b>bold</b> option'));
    }

    public function test_empty_content_stays_empty(): void
    {
        $this->assertSame('', RichText::text(null));
        $this->assertSame('', RichText::text('  '));
        $this->assertSame('', RichText::html(null));
    }
}
