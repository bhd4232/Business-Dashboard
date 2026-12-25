<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * An HTML page drawn into a PDF by mPDF in the bundled Anek Bangla font, so Bangla names and the taka sign print
 * correctly (dompdf shows them as empty boxes). Used by the reseller's balance voucher and the shared payout voucher.
 */
class BanglaPdf
{
    /** @param  array<string, mixed>  $config  extra mPDF settings, e.g. use_kwt for a long report */
    public static function render(string $html, string $title, string $format = 'A5', array $config = []): string
    {
        $temp = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($temp);
        $defaults = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 14, 'margin_bottom' => 14,
            'tempDir' => $temp,
            'fontDir' => array_merge($defaults['fontDir'], [resource_path('fonts/anek-bangla')]),
            'fontdata' => $fonts['fontdata'] + [
                // useOTL: the font's own OpenType rules join the Bangla letters.
                'anekbangla' => ['R' => 'AnekBangla-Regular.ttf', 'B' => 'AnekBangla-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'anekbangla',
            'default_font_size' => 10,
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'useSubstitutions' => false,
            ...$config,
        ]);
        $pdf->SetTitle($title);
        $pdf->WriteHTML($html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
