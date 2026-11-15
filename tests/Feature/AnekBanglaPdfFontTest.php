<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Tests\TestCase;

/**
 * Owner request 2026-11-13: the order summary PDF uses the ERP's own Anek Bangla font. mPDF cannot read the font as the
 * browser files ship it, so resources/fonts/anek-bangla/AnekBangla-{Regular,Bold}.ttf are built from them by
 * scripts/build-anek-bangla-ttf.py. This guards the two things that script fixes: mPDF must load the font, and it must
 * keep the 'blws' and 'cjct' shaping features (mPDF drops a feature that starts with the same lookup as another one),
 * without which হু, শু, রু, সু ... come out as a plain consonant with a loose ু under it.
 */
class AnekBanglaPdfFontTest extends TestCase
{
    private string $temp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temp = sys_get_temp_dir().'/anek-pdf-font-test-'.uniqid();
        File::ensureDirectoryExists($this->temp);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temp);

        parent::tearDown();
    }

    private function shaper(string $weight = 'R'): object
    {
        $fonts = (new FontVariables)->getDefaults();
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'tempDir' => $this->temp,
            'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [resource_path('fonts/anek-bangla')]),
            'fontdata' => $fonts['fontdata'] + [
                'anekbangla' => ['R' => 'AnekBangla-Regular.ttf', 'B' => 'AnekBangla-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'anekbangla',
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
        ]);
        $mpdf->AddPage();
        $mpdf->SetFont('anekbangla', $weight === 'B' ? 'B' : '', 14);

        return new class($mpdf)
        {
            public function __construct(public Mpdf $mpdf) {}

            /** How many glyphs mPDF makes of this text (a ligature is one). */
            public function glyphs(string $text): int
            {
                $otl = (fn () => $this->otl)->call($this->mpdf);
                $otl->applyOTL($text, 0xFF);

                return count($otl->OTLdata['char_data']);
            }

            /** @return list<string> */
            public function features(): array
            {
                return array_keys($this->mpdf->CurrentFont['GSUBFeatures']['bng2']['DFLT'] ?? []);
            }
        };
    }

    public function test_the_font_files_are_in_the_repository(): void
    {
        foreach (['Regular', 'Bold'] as $weight) {
            $this->assertFileExists(resource_path("fonts/anek-bangla/AnekBangla-{$weight}.ttf"));
        }

        $this->assertFileExists(resource_path('fonts/anek-bangla/OFL.txt'));
        $this->assertFileExists(base_path('scripts/build-anek-bangla-ttf.py'));
    }

    public function test_mpdf_keeps_the_below_base_and_conjunct_features(): void
    {
        $features = $this->shaper()->features();

        foreach (['akhn', 'cjct', 'blwf', 'blws', 'pres', 'psts'] as $tag) {
            $this->assertContains($tag, $features, "mPDF lost the '{$tag}' feature of the font.");
        }
    }

    public function test_the_special_u_kar_forms_are_made_in_regular_and_bold(): void
    {
        foreach (['R', 'B'] as $weight) {
            $shaper = $this->shaper($weight);

            // These join with their ু / ৃ into one glyph ...
            foreach (['হু', 'শু', 'গু', 'হৃ'] as $word) {
                $this->assertSame(1, $shaper->glyphs($word), "{$word} ({$weight}) should be one joined glyph.");
            }

            // ... and these stay a consonant plus a sign, with the sign placed under it.
            foreach (['কু', 'সু', 'রু'] as $word) {
                $this->assertSame(2, $shaper->glyphs($word), "{$word} ({$weight}) is a consonant and a sign.");
            }
        }
    }

    public function test_conjuncts_join_into_one_glyph(): void
    {
        $shaper = $this->shaper();

        foreach (['ক্ষ', 'জ্ঞ', 'ন্দ', 'স্ত'] as $conjunct) {
            $this->assertSame(1, $shaper->glyphs($conjunct), "{$conjunct} should be one conjunct glyph.");
        }
    }
}
