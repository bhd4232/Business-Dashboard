<?php

namespace App\Services;

use Filament\Support\Colors\Color;

/**
 * Expands a single hex color into the 50–950 Filament/Tailwind shade ladder
 * used by the admin panel's CSS custom properties (--primary-50 .. --primary-950).
 *
 * Delegates the actual shade math to Filament's own OKLCH-based
 * Color::generatePalette(), which is what Filament's compiled CSS already
 * expects — reimplementing HSL shade math by hand would risk producing
 * colors that don't match how Filament renders a static Color::* palette.
 */
class DynamicColorService
{
    public const DEFAULT_COLOR = '#F59E0B';

    /** Let the background brightness choose white or dark text. */
    public const FOREGROUND_AUTO = 'auto';

    /** Always use white text on the company colour. */
    public const FOREGROUND_WHITE = 'white';

    /** Always use dark text on the company colour. */
    public const FOREGROUND_DARK = 'dark';

    public const FOREGROUNDS = [
        self::FOREGROUND_AUTO,
        self::FOREGROUND_WHITE,
        self::FOREGROUND_DARK,
    ];

    public const WHITE_TEXT = '#ffffff';

    public const DARK_TEXT = '#1c1917';

    /** The exact company colour, falling back to the safe default. */
    public function color(string $hex): string
    {
        return $this->normalizeHex($hex);
    }

    /**
     * @return array<string, string> shade (50..950) => CSS color value
     */
    public function generateShades(string $hex): array
    {
        $hex = $this->normalizeHex($hex);

        return Color::generatePalette($hex);
    }

    /**
     * The text colour that sits on the company colour. "auto" compares the
     * contrast of white and the panel's dark ink against the supplied hex and
     * picks the stronger one; the owner can force white or dark in the
     * company's dashboard colour settings.
     */
    public function foregroundColor(string $hex, ?string $mode = self::FOREGROUND_AUTO): string
    {
        $mode = in_array($mode, self::FOREGROUNDS, true) ? $mode : self::FOREGROUND_AUTO;

        return match ($mode) {
            self::FOREGROUND_WHITE => self::WHITE_TEXT,
            self::FOREGROUND_DARK => self::DARK_TEXT,
            default => $this->autoForeground($hex),
        };
    }

    protected function autoForeground(string $hex): string
    {
        $background = $this->relativeLuminance($hex);
        $white = $this->relativeLuminance(self::WHITE_TEXT);
        $dark = $this->relativeLuminance(self::DARK_TEXT);

        $whiteContrast = ($white + 0.05) / ($background + 0.05);
        $darkContrast = ($background + 0.05) / ($dark + 0.05);

        return $whiteContrast >= $darkContrast ? self::WHITE_TEXT : self::DARK_TEXT;
    }

    protected function relativeLuminance(string $hex): float
    {
        [$red, $green, $blue] = $this->rgb($hex);

        $channel = fn (int $value): float => ($value / 255) <= 0.04045
            ? ($value / 255) / 12.92
            : (($value / 255 + 0.055) / 1.055) ** 2.4;

        return 0.2126 * $channel($red) + 0.7152 * $channel($green) + 0.0722 * $channel($blue);
    }

    /** @return array{0: int, 1: int, 2: int} */
    protected function rgb(string $hex): array
    {
        $hex = ltrim($this->normalizeHex($hex), '#');

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * @return array<string, string> CSS custom property declarations, e.g. "--primary-500: oklch(...)"
     */
    public function cssVariables(string $hex, string $prefix = 'primary', ?string $foregroundMode = null): array
    {
        $declarations = [];

        foreach ($this->generateShades($hex) as $shade => $color) {
            $declarations[] = "--{$prefix}-{$shade}: {$color}";
        }

        if ($foregroundMode !== null) {
            $declarations[] = "--{$prefix}-foreground: ".$this->foregroundColor($hex, $foregroundMode);
        }

        return $declarations;
    }

    protected function normalizeHex(string $hex): string
    {
        $hex = trim($hex);

        return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? $hex : self::DEFAULT_COLOR;
    }
}
