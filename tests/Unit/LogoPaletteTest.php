<?php

namespace Tests\Unit;

use App\Models\Customer;
use App\Support\LogoPalette;
use GdImage;
use PHPUnit\Framework\TestCase;

/** Storefront redesign, DESIGN.md §5.4: the main colours of a logo, found on the server with GD. */
class LogoPaletteTest extends TestCase
{
    public function test_a_single_brand_colour_is_found(): void
    {
        $image = $this->canvas(80, 40, transparent: true);
        $this->rect($image, 0, 0, 79, 39, '#1E88E5');

        $this->assertSame(['#1E88E5'], LogoPalette::fromBinary($this->png($image)));
    }

    public function test_two_colours_come_dominant_first(): void
    {
        $image = $this->canvas(90, 40, transparent: true);
        $this->rect($image, 0, 0, 59, 39, '#E53935');   // two thirds red
        $this->rect($image, 60, 0, 89, 39, '#1E88E5');  // one third blue

        $this->assertSame(['#E53935', '#1E88E5'], LogoPalette::fromBinary($this->png($image)));
    }

    public function test_a_transparent_background_is_ignored(): void
    {
        $image = $this->canvas(90, 90, transparent: true);
        $this->rect($image, 30, 30, 59, 59, '#2E7D32');

        $this->assertSame(['#2E7D32'], LogoPalette::fromBinary($this->png($image)));
    }

    public function test_a_white_background_is_ignored(): void
    {
        $image = $this->canvas(90, 90, transparent: false);
        $this->rect($image, 0, 0, 89, 89, '#FFFFFF');
        $this->rect($image, 20, 20, 39, 39, '#6A1B9A');

        $this->assertSame(['#6A1B9A'], LogoPalette::fromBinary($this->png($image)));
    }

    public function test_a_large_logo_is_scaled_down_and_still_read(): void
    {
        $image = $this->canvas(600, 200, transparent: true);
        $this->rect($image, 0, 0, 599, 199, '#F4511E');

        $palette = LogoPalette::fromBinary($this->png($image));

        $this->assertCount(1, $palette);
        $this->assertColourNear('#F4511E', $palette[0]);
    }

    public function test_an_all_grey_logo_gives_its_darkest_strong_grey(): void
    {
        $image = $this->canvas(90, 40, transparent: true);
        $this->rect($image, 0, 0, 59, 39, '#9E9E9E');
        $this->rect($image, 60, 0, 89, 39, '#424242');

        $this->assertSame(['#424242'], LogoPalette::fromBinary($this->png($image)));
    }

    public function test_readable_darkens_until_white_text_has_enough_contrast(): void
    {
        foreach (['#FFD600', '#4FC3F7', '#9E9E9E', '#FFFFFF', '#E53935'] as $colour) {
            $readable = LogoPalette::readable($colour);

            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $readable);
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($readable), "{$colour} → {$readable}");
        }

        // A colour that is already dark enough is left as it is.
        $this->assertSame('#4B3EC4', LogoPalette::readable('#4b3ec4'));
        $this->assertSame(LogoPalette::readable('#FFD600'), LogoPalette::best(['#FFD600', '#000080']));
        $this->assertNull(LogoPalette::best([]));
    }

    public function test_every_ready_reseller_colour_is_readable_with_white_text(): void
    {
        $this->assertCount(6, Customer::RESELLER_COLOR_PRESETS);

        foreach (Customer::RESELLER_COLOR_PRESETS as $key => $preset) {
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($preset['hex']), $key);
            $this->assertSame($preset['hex'], LogoPalette::readable($preset['hex']), $key);
        }
    }

    public function test_svg_fill_colours_are_read(): void
    {
        $svg = <<<'SVG'
            <?xml version="1.0" encoding="UTF-8"?>
            <svg xmlns="http://www.w3.org/2000/svg" width="200" height="100" viewBox="0 0 200 100">
              <rect x="0" y="0" width="200" height="100" fill="#ffffff"/>
              <rect x="0" y="0" width="140" height="100" fill="#1E88E5"/>
              <circle cx="170" cy="50" r="25" style="fill:#e53935"/>
              <path d="M0 0" stroke="#e53935"/>
            </svg>
            SVG;

        // Without Imagick the colour attributes are read: the red is written twice, so it comes first.
        $this->assertSame(['#E53935', '#1E88E5'], LogoPalette::fromSvg($svg, useImagick: false));
        $this->assertSame(['#E53935', '#1E88E5'], LogoPalette::fromSvgMarkup($svg));

        // Through fromBinary (Imagick draws it when it can: the blue covers most of the picture).
        $palette = LogoPalette::fromBinary($svg);
        $this->assertCount(2, $palette);
        $this->assertContains('#1E88E5', array_map(fn (string $hex): string => $this->nearest($hex, ['#1E88E5', '#E53935']), $palette));
        $this->assertContains('#E53935', array_map(fn (string $hex): string => $this->nearest($hex, ['#1E88E5', '#E53935']), $palette));
    }

    public function test_a_three_digit_svg_colour_and_a_grey_only_svg(): void
    {
        $this->assertSame(['#FF6600'], LogoPalette::fromSvgMarkup('<svg><g fill="#f60"/></svg>'));
        $this->assertSame(['#333333'], LogoPalette::fromSvgMarkup('<svg><g fill="#333333"/><g fill="#999"/></svg>'));
        $this->assertSame([], LogoPalette::fromSvgMarkup('<svg><g fill="#fff"/></svg>'));
    }

    public function test_garbage_bytes_and_missing_files_give_nothing(): void
    {
        $this->assertSame([], LogoPalette::fromBinary('not an image at all'));
        $this->assertSame([], LogoPalette::fromBinary(''));
        $this->assertSame([], LogoPalette::fromBinary(random_bytes(512)));
        $this->assertSame([], LogoPalette::fromBinary("\x89PNG\r\n\x1a\nbroken"));
    }

    public function test_at_most_the_asked_number_of_colours_is_returned(): void
    {
        $image = $this->canvas(96, 16, transparent: true);
        foreach (['#E53935', '#1E88E5', '#43A047', '#FB8C00', '#8E24AA', '#00ACC1'] as $i => $colour) {
            $this->rect($image, $i * 16, 0, $i * 16 + 15, 15, $colour);
        }

        $this->assertCount(5, LogoPalette::fromBinary($this->png($image)));
        $this->assertCount(2, LogoPalette::fromBinary($this->png($image), 2));
    }

    // ------------------------------------------------------------------ helpers

    protected function canvas(int $width, int $height, bool $transparent): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, $transparent ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocate($image, 255, 255, 255));

        return $image;
    }

    protected function rect(GdImage $image, int $x1, int $y1, int $x2, int $y2, string $hex): void
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        imagefilledrectangle($image, $x1, $y1, $x2, $y2, imagecolorallocate($image, $r, $g, $b));
    }

    protected function png(GdImage $image): string
    {
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    protected function contrast(string $hex): float
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return LogoPalette::contrastWithWhite($r, $g, $b);
    }

    protected function assertColourNear(string $expected, string $actual, int $tolerance = 8): void
    {
        $e = sscanf($expected, '#%02x%02x%02x');
        $a = sscanf($actual, '#%02x%02x%02x');

        foreach ([0, 1, 2] as $i) {
            $this->assertLessThanOrEqual($tolerance, abs($e[$i] - $a[$i]), "{$actual} is not close to {$expected}");
        }
    }

    /** @param list<string> $choices */
    protected function nearest(string $hex, array $choices): string
    {
        $a = sscanf($hex, '#%02x%02x%02x');

        usort($choices, function (string $x, string $y) use ($a): int {
            $dx = array_sum(array_map(fn (int $p, int $q): int => abs($p - $q), $a, sscanf($x, '#%02x%02x%02x')));
            $dy = array_sum(array_map(fn (int $p, int $q): int => abs($p - $q), $a, sscanf($y, '#%02x%02x%02x')));

            return $dx <=> $dy;
        });

        return $choices[0];
    }
}
