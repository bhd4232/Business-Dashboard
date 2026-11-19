<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Owner request 2026-11-16: Bangla text in the admin panels is set in Anek Bangla, the font the ERP already
 * ships (resources/fonts/anek-bangla). Only the Bengali script is declared, so English letters and digits keep
 * Filament's own font.
 */
class AnekBanglaFontTest extends TestCase
{
    public function test_the_font_file_and_licence_ship_with_the_erp(): void
    {
        $this->assertFileExists(resource_path('fonts/anek-bangla/anek-bangla-bengali-wght-normal.woff2'));
        $this->assertFileExists(resource_path('fonts/anek-bangla/OFL.txt'));
    }

    public function test_the_shared_stylesheet_declares_only_the_bengali_script_and_puts_it_after_the_latin_font(): void
    {
        $css = (string) file_get_contents(resource_path('css/filament/anek-bangla.css'));

        $this->assertStringContainsString("font-family: 'Anek Bangla'", $css);
        $this->assertStringContainsString('U+0980-09FE', $css, 'The Bengali block must be covered.');
        $this->assertStringContainsString("--font-family: 'Inter Variable', 'Anek Bangla'", $css);
        $this->assertStringNotContainsString('anek-bangla-latin', $css, 'English letters keep the panel font.');
    }

    public function test_every_admin_style_theme_imports_the_stylesheet(): void
    {
        foreach (['admin', 'ims', 'trade'] as $theme) {
            $this->assertStringContainsString(
                "@import '../anek-bangla.css';",
                (string) file_get_contents(resource_path("css/filament/{$theme}/theme.css")),
                "The {$theme} theme must import the Anek Bangla stylesheet.",
            );
        }
    }
}
