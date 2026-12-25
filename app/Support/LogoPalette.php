<?php

namespace App\Support;

use App\Models\Company;
use App\Services\CompanyStorageService;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Finds the main colours of a logo (storefront redesign, DESIGN.md §5.4), so a reseller's store or the company's
 * storefront palette can follow its logo. Pure PHP: GD for PNG / JPEG / WebP / GIF; an SVG is drawn with Imagick
 * when it is installed, otherwise its fill / stroke / stop-color hex values are read. No outside service.
 *
 * Steps: scale down to at most 96 px; skip transparent pixels (alpha over 50 %), near-white, near-black and
 * low-saturation grey pixels; bucket the rest at 5 bits per channel and score each bucket by
 * pixel count x (0.5 + saturation); merge buckets closer than ΔE 12 and keep up to five colours, strongest first.
 * A logo with no colour at all (grey or black only) gives its darkest strong grey.
 *
 * A bad, missing or unreadable file never throws: the result is then an empty list.
 */
final class LogoPalette
{
    /** The longest side the image is scaled down to before its pixels are counted. */
    public const SAMPLE_SIZE = 96;

    /** Buckets closer than this (CIE76 ΔE) are one colour. */
    public const MERGE_DISTANCE = 12.0;

    /** A colour has to cover at least this share of the coloured pixels (drops anti-aliased edges and specks). */
    public const MIN_SHARE = 0.03;

    /** White text on the chosen colour needs at least this contrast (WCAG AA). */
    public const MIN_CONTRAST = 4.5;

    /** Largest file read, so a huge upload cannot exhaust memory. */
    protected const MAX_BYTES = 8 * 1024 * 1024;

    /**
     * The main colours of a file on a storage disk.
     *
     * @return list<string> '#RRGGBB', strongest first
     */
    public static function extract(string $disk, string $path, int $max = 5): array
    {
        try {
            if (blank($path) || ! Storage::disk($disk)->exists($path)) {
                return [];
            }

            $bytes = Storage::disk($disk)->get($path);
        } catch (Throwable) {
            return [];
        }

        return is_string($bytes) ? self::fromBinary($bytes, $max) : [];
    }

    /**
     * The main colours of a company's public file (a logo path as stored in a form), found on whichever public
     * disk holds it. Another company's path, or a missing file, gives [].
     *
     * @return list<string>
     */
    public static function forPublicFile(?string $path, ?Company $company, int $max = 5): array
    {
        if (blank($path)) {
            return [];
        }

        try {
            $bytes = app(CompanyStorageService::class)->readPublic($path, $company);
        } catch (Throwable) {
            return [];
        }

        return is_string($bytes) ? self::fromBinary($bytes, $max) : [];
    }

    /**
     * @return list<string>
     */
    public static function fromBinary(string $bytes, int $max = 5): array
    {
        $max = max(1, $max);

        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return [];
        }

        try {
            if (self::looksLikeSvg($bytes)) {
                return self::fromSvg($bytes, $max);
            }

            if (! self::looksLikeRaster($bytes)) {
                return [];
            }

            $image = self::quietly(fn (): mixed => imagecreatefromstring($bytes));

            return $image instanceof GdImage ? self::fromImage($image, $max) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * An SVG's colours: drawn with Imagick when it can, otherwise read from its colour attributes.
     *
     * @return list<string>
     */
    public static function fromSvg(string $svg, int $max = 5, bool $useImagick = true): array
    {
        if ($useImagick) {
            $png = self::rasteriseSvg($svg);

            if ($png !== null) {
                $image = self::quietly(fn (): mixed => imagecreatefromstring($png));
                $colours = $image instanceof GdImage ? self::fromImage($image, $max) : [];

                if ($colours !== []) {
                    return $colours;
                }
            }
        }

        return self::fromSvgMarkup($svg, $max);
    }

    /**
     * The colour to use from a palette: the strongest one, darkened until white text on it is readable.
     *
     * @param  array<int, string>  $palette
     */
    public static function best(array $palette): ?string
    {
        foreach ($palette as $colour) {
            $hex = self::normalise($colour);

            if ($hex !== null) {
                return self::readable($hex);
            }
        }

        return null;
    }

    /** Darkens a colour, keeping its hue, until white text on it reaches a contrast of 4.5:1. */
    public static function readable(string $hex): string
    {
        $hex = self::normalise($hex) ?? '#000000';
        [$r, $g, $b] = self::rgb($hex);

        for ($step = 0; $step < 100 && self::contrastWithWhite($r, $g, $b) < self::MIN_CONTRAST; $step++) {
            $r *= 0.96;
            $g *= 0.96;
            $b *= 0.96;
        }

        return self::hex((int) floor($r), (int) floor($g), (int) floor($b));
    }

    /** The WCAG contrast ratio of white text on a colour. */
    public static function contrastWithWhite(float $r, float $g, float $b): float
    {
        return 1.05 / (self::luminance($r, $g, $b) + 0.05);
    }

    /** '#RRGGBB' (upper case) from '#RGB' / '#RRGGBB', or null. */
    public static function normalise(?string $value): ?string
    {
        $value = strtoupper(trim((string) $value));

        if (preg_match('/^#([0-9A-F])([0-9A-F])([0-9A-F])$/', $value, $m)) {
            return '#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3];
        }

        return preg_match('/^#[0-9A-F]{6}$/', $value) ? $value : null;
    }

    // ------------------------------------------------------------------ raster images

    /**
     * @return list<string>
     */
    protected static function fromImage(GdImage $source, int $max): array
    {
        $image = self::sample($source);
        $width = imagesx($image);
        $height = imagesy($image);

        /** @var array<int, array{n: int, r: int, g: int, b: int}> $buckets */
        $buckets = [];
        /** @var array<int, array{n: int, r: int, g: int, b: int}> $greys */
        $greys = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixel = imagecolorat($image, $x, $y);
                $alpha = ($pixel >> 24) & 0x7F;

                // GD alpha runs 0 (opaque) .. 127 (transparent): over half see-through is background.
                if ($alpha > 63) {
                    continue;
                }

                $r = ($pixel >> 16) & 0xFF;
                $g = ($pixel >> 8) & 0xFF;
                $b = $pixel & 0xFF;
                $key = (($r >> 3) << 10) | (($g >> 3) << 5) | ($b >> 3);

                match (self::kind($r, $g, $b)) {
                    'colour' => self::add($buckets, $key, $r, $g, $b),
                    'grey', 'black' => self::add($greys, $key, $r, $g, $b),
                    default => null,
                };
            }
        }

        unset($image);

        if ($buckets === []) {
            $grey = self::darkestStrongGrey($greys);

            return $grey === null ? [] : [$grey];
        }

        return self::rank($buckets, $max);
    }

    /** A true-colour copy no larger than SAMPLE_SIZE, transparency kept. */
    protected static function sample(GdImage $source): GdImage
    {
        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $longest = max($width, $height);

        if ($longest <= self::SAMPLE_SIZE) {
            return $source;
        }

        $scale = self::SAMPLE_SIZE / $longest;
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $sample = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($sample, false);
        imagesavealpha($sample, true);
        imagefill($sample, 0, 0, imagecolorallocatealpha($sample, 0, 0, 0, 127));
        imagecopyresampled($sample, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $sample;
    }

    /**
     * @param  array<int, array{n: int, r: int, g: int, b: int}>  $buckets
     */
    protected static function add(array &$buckets, int $key, int $r, int $g, int $b, int $weight = 1): void
    {
        $buckets[$key] ??= ['n' => 0, 'r' => 0, 'g' => 0, 'b' => 0];
        $buckets[$key]['n'] += $weight;
        $buckets[$key]['r'] += $r * $weight;
        $buckets[$key]['g'] += $g * $weight;
        $buckets[$key]['b'] += $b * $weight;
    }

    /** 'white', 'black', 'grey' (low saturation) or 'colour'. */
    protected static function kind(int $r, int $g, int $b): string
    {
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);

        if ($min >= 235) {
            return 'white';
        }

        if ($max <= 30) {
            return 'black';
        }

        $saturation = ($max - $min) / $max;

        if ($saturation < 0.18 || ($max - $min) < 24) {
            return $max >= 225 ? 'white' : 'grey';
        }

        return 'colour';
    }

    /**
     * Scores the buckets, merges near ones and returns up to $max colours, strongest first.
     *
     * @param  array<int, array{n: int, r: int, g: int, b: int}>  $buckets
     * @return list<string>
     */
    protected static function rank(array $buckets, int $max): array
    {
        $total = 0;
        $items = [];

        foreach ($buckets as $bucket) {
            [$r, $g, $b] = [$bucket['r'] / $bucket['n'], $bucket['g'] / $bucket['n'], $bucket['b'] / $bucket['n']];
            $total += $bucket['n'];
            $items[] = $bucket + ['score' => $bucket['n'] * (0.5 + self::saturation($r, $g, $b))];
        }

        usort($items, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        /** @var list<array{n: int, r: int, g: int, b: int, score: float, weight: int, lab: array{0: float, 1: float, 2: float}}> $kept */
        $kept = [];

        foreach ($items as $item) {
            $lab = self::lab($item['r'] / $item['n'], $item['g'] / $item['n'], $item['b'] / $item['n']);
            $merged = false;

            foreach ($kept as $i => $colour) {
                if (self::deltaE($lab, $colour['lab']) < self::MERGE_DISTANCE) {
                    // The stronger colour keeps its look; the weaker one only adds to its weight and score.
                    $kept[$i]['weight'] += $item['n'];
                    $kept[$i]['score'] += $item['score'];
                    $merged = true;
                    break;
                }
            }

            if (! $merged) {
                $kept[] = $item + ['weight' => $item['n'], 'lab' => $lab];
            }
        }

        usort($kept, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $colours = [];

        foreach ($kept as $index => $colour) {
            if ($index > 0 && $colour['weight'] < $total * self::MIN_SHARE) {
                continue;
            }

            $colours[] = self::hex(
                (int) round($colour['r'] / $colour['n']),
                (int) round($colour['g'] / $colour['n']),
                (int) round($colour['b'] / $colour['n']),
            );

            if (count($colours) >= $max) {
                break;
            }
        }

        return $colours;
    }

    /**
     * @param  array<int, array{n: int, r: int, g: int, b: int}>  $greys
     */
    protected static function darkestStrongGrey(array $greys): ?string
    {
        $total = array_sum(array_column($greys, 'n'));

        if ($total === 0) {
            return null;
        }

        $darkest = null;

        foreach ($greys as $grey) {
            if ($grey['n'] < $total * 0.05) {
                continue;
            }

            $colour = [(int) round($grey['r'] / $grey['n']), (int) round($grey['g'] / $grey['n']), (int) round($grey['b'] / $grey['n'])];

            if ($darkest === null || array_sum($colour) < array_sum($darkest)) {
                $darkest = $colour;
            }
        }

        return $darkest === null ? null : self::hex(...$darkest);
    }

    // ------------------------------------------------------------------------- SVG

    /** PNG, JPEG, GIF or WebP, by their first bytes. */
    protected static function looksLikeRaster(string $bytes): bool
    {
        return str_starts_with($bytes, "\x89PNG\r\n\x1a\n")
            || str_starts_with($bytes, "\xFF\xD8\xFF")
            || str_starts_with($bytes, 'GIF87a')
            || str_starts_with($bytes, 'GIF89a')
            || (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP');
    }

    /** Runs a GD call with its warnings about a broken file silenced (a bad file just gives no colours). */
    protected static function quietly(callable $callback): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }

    protected static function looksLikeSvg(string $bytes): bool
    {
        $head = ltrim(substr($bytes, 0, 2048));

        return (str_starts_with($head, '<') && stripos($head, '<svg') !== false)
            || (str_starts_with($head, '<?xml') && stripos($bytes, '<svg') !== false);
    }

    /** The SVG drawn to PNG bytes by Imagick, or null when Imagick (or its SVG reader) is not there. */
    protected static function rasteriseSvg(string $svg): ?string
    {
        if (! class_exists(\Imagick::class)) {
            return null;
        }

        try {
            if (\Imagick::queryFormats('SVG') === []) {
                return null;
            }

            $imagick = new \Imagick;
            $imagick->setBackgroundColor(new \ImagickPixel('transparent'));
            $imagick->readImageBlob(self::safeSvg($svg));
            $imagick->setImageFormat('png32');
            $imagick->thumbnailImage(self::SAMPLE_SIZE, self::SAMPLE_SIZE, true);
            $png = $imagick->getImageBlob();
            $imagick->clear();

            return $png !== '' ? $png : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Strips what could make the SVG reader load anything else: doctype / entities, scripts, images and links. */
    protected static function safeSvg(string $svg): string
    {
        $svg = preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?\s*>/is', '', $svg) ?? '';
        $svg = preg_replace('/<!ENTITY[^>]*>/is', '', $svg) ?? '';
        $svg = preg_replace('#<(script|foreignObject|image|use)\b[^>]*/>#is', '', $svg) ?? '';
        $svg = preg_replace('#<(script|foreignObject|image|use)\b.*?</\1\s*>#is', '', $svg) ?? '';

        return preg_replace('/\s(?:xlink:)?href\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $svg) ?? '';
    }

    /**
     * The fill / stroke / stop-color hex values of the SVG source, scored by how often each appears.
     *
     * @return list<string>
     */
    public static function fromSvgMarkup(string $svg, int $max = 5): array
    {
        preg_match_all('/(?:fill|stroke|stop-color|color)\s*(?:=\s*["\']|:)\s*(#[0-9a-f]{6}\b|#[0-9a-f]{3}\b)/i', $svg, $matches);

        $buckets = [];
        $greys = [];

        foreach ($matches[1] as $value) {
            $hex = self::normalise($value);

            if ($hex === null) {
                continue;
            }

            [$r, $g, $b] = self::rgb($hex);
            $key = (($r >> 3) << 10) | (($g >> 3) << 5) | ($b >> 3);

            match (self::kind($r, $g, $b)) {
                'colour' => self::add($buckets, $key, $r, $g, $b),
                'grey', 'black' => self::add($greys, $key, $r, $g, $b),
                default => null,
            };
        }

        if ($buckets === []) {
            $grey = self::darkestStrongGrey($greys);

            return $grey === null ? [] : [$grey];
        }

        // Every value counts the same, so the first-written colour wins a tie (rank() keeps the order of equals).
        return self::rank($buckets, max(1, $max));
    }

    // ---------------------------------------------------------------- colour maths

    /** @return array{0: int, 1: int, 2: int} */
    protected static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    protected static function hex(int $r, int $g, int $b): string
    {
        return sprintf('#%02X%02X%02X', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
    }

    protected static function saturation(float $r, float $g, float $b): float
    {
        $max = max($r, $g, $b);

        return $max <= 0 ? 0.0 : ($max - min($r, $g, $b)) / $max;
    }

    protected static function luminance(float $r, float $g, float $b): float
    {
        $lin = static function (float $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
    }

    /** @return array{0: float, 1: float, 2: float} CIE L*a*b* (D65) */
    protected static function lab(float $r, float $g, float $b): array
    {
        $lin = static function (float $c): float {
            $c /= 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = [$lin($r), $lin($g), $lin($b)];

        $x = ($r * 0.4124 + $g * 0.3576 + $b * 0.1805) / 0.95047;
        $y = ($r * 0.2126 + $g * 0.7152 + $b * 0.0722);
        $z = ($r * 0.0193 + $g * 0.1192 + $b * 0.9505) / 1.08883;

        $f = static fn (float $t): float => $t > 0.008856 ? $t ** (1 / 3) : (7.787 * $t) + (16 / 116);
        [$fx, $fy, $fz] = [$f($x), $f($y), $f($z)];

        return [(116 * $fy) - 16, 500 * ($fx - $fy), 200 * ($fy - $fz)];
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $a
     * @param  array{0: float, 1: float, 2: float}  $b
     */
    protected static function deltaE(array $a, array $b): float
    {
        return sqrt((($a[0] - $b[0]) ** 2) + (($a[1] - $b[1]) ** 2) + (($a[2] - $b[2]) ** 2));
    }
}
