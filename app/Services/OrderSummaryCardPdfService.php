<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The order summary card as a real, one-page PDF (owner request 2026-11-13).
 *
 * Until 2026-11-13 the PDF was only the card picture wrapped in a PDF page with a link laid over it. Some PDF
 * viewers (a phone's built-in viewer, a chat app's preview) show such a page as a flat picture and ignore the link,
 * so the "Track your Parcel" button did nothing for the customer. Now the page is drawn as text and shapes by mPDF
 * (resources/views/orders/summary-card-pdf/*.blade.php) in the ERP's own Anek Bangla font: sharp at any zoom, a few kilobytes instead of a megabyte,
 * the text can be selected, and the button is a link over its whole size. mPDF shapes Bangla itself (OpenType layout
 * of the bundled Anek Bangla), so conjuncts such as ক্ষ and স্ত্র join correctly without any server library.
 *
 * The page is 540 pt (7.5 in) wide and exactly as tall as the card needs. The card is written section by section
 * (header, details, items, totals, due, footer) on a very tall page to learn where each section starts and ends;
 * then it is written again on a page of the right height, with the rounded boxes (cards, button, items header,
 * due box) drawn behind the text of their section, because mPDF cannot round the corners of a table cell.
 */
class OrderSummaryCardPdfService
{
    /** Page width. A card pixel is half a point, as it was when the card was a picture. */
    public const PAGE_WIDTH_PT = 540;

    private const SIDE_PT = 28;

    private const GAP_PT = 14;

    /** One of the two detail columns; its content is inset by a 1 pt border and 13 pt padding on each side. */
    private const COLUMN_PT = 235;

    private const COLUMN_PADDING_PT = 28;

    private const BUTTON_HEIGHT_PT = 31;

    private const ITEMS_HEAD_PT = 30;

    private const NOTE_WIDTH_PT = 250;

    private const TOTALS_WIDTH_PT = 220;

    private const DUE_HEIGHT_PT = 44;

    private const CLOSING_BAND_PT = 7;

    private const CLOSING_GAP_PT = 18;

    /** Space before each section, in points. */
    private const GAPS_PT = ['details' => 17, 'items' => 17, 'totals' => 15, 'due' => 4, 'footer' => 22];

    /** The first pass lays the card out on a page this tall (mm), far more than any order needs. */
    private const MEASURE_HEIGHT_MM = 3000;

    private const MM_PER_PT = 25.4 / 72;

    /** The logo is shrunk to fit inside this box (pt). */
    private const LOGO_WIDTH_PT = 230;

    private const LOGO_HEIGHT_PT = 60;

    /**
     * What the button's link points to while the card is written. The real tracking page replaces it afterwards, so
     * the address is never run through the HTML parser (which would change an & or a space in it) and the button's
     * link can always be found.
     */
    private const BUTTON_PLACEHOLDER = 'https://track-button.invalid/';

    private const NAVY = '#0f2a43';

    private const ACCENT = '#ff6a00';

    private const GREEN = '#16a34a';

    private const SOFT = '#f8fafc';

    private const LINE = '#e2e8f0';

    public function __construct(protected OrderSummaryCardService $cards) {}

    /** True when this server can make the PDF (mPDF with the bundled font; it needs no Pango or Imagick). */
    public function canRender(): bool
    {
        return $this->problem() === null;
    }

    /** Why this server cannot make the PDF, or null when it can. */
    public function problem(): ?string
    {
        return match (true) {
            ! class_exists(Mpdf::class) => 'The PDF library (mPDF) is not installed. Run composer install.',
            ! extension_loaded('mbstring') || ! extension_loaded('gd') => 'The PHP mbstring and gd extensions are needed to make the PDF.',
            ! is_file($this->fontFile('Regular')) || ! is_file($this->fontFile('Bold')) => 'The Anek Bangla font files are missing from resources/fonts/anek-bangla.',
            ! $this->prepareTempDirectory() => 'The folder storage/framework/cache/mpdf cannot be written to.',
            default => null,
        };
    }

    /** The PDF bytes for this order, or null when this server cannot make the PDF. */
    public function render(Order $order): ?string
    {
        if (! $this->canRender()) {
            return null;
        }

        return $this->renderCard($this->cards->buildForPdf($order));
    }

    /**
     * @param  array<string, mixed>  $card  OrderSummaryCardService::buildForPdf()
     */
    public function renderCard(array $card): string
    {
        $parts = $this->parts($card);
        $css = view('orders.summary-card-pdf.style')->render();
        $url = (string) data_get(collect($card['order_rows'])->firstWhere('key', 'track_button'), 'value', '');
        $context = [
            'dueColor' => ($card['payment']['key'] ?? '') === 'paid' ? self::GREEN : self::ACCENT,
            'hasNote' => filled($card['note'] ?? null),
        ];

        // Pass 1: where does every section start and end, and where is the button?
        $measure = $this->mpdf(self::MEASURE_HEIGHT_MM, $css);
        $plan = $this->write($measure, $parts, $context, null);
        $button = $url === '' ? null : $this->buttonCenter($measure);
        $closingTop = $plan['end'] / self::MM_PER_PT + self::CLOSING_GAP_PT;

        // Pass 2: the same card on a page that is exactly that tall, with the boxes behind the text.
        $pdf = $this->mpdf(($closingTop + self::CLOSING_BAND_PT) * self::MM_PER_PT, $css);
        // The title shown in a viewer's tab or file list: printable ASCII only, like the file name.
        $pdf->SetTitle(trim('Order summary '.preg_replace('/[^\x20-\x7E]/', '', (string) ($card['invoice'] ?? ''))));
        $this->write($pdf, $parts, $context, ['sections' => $plan['sections'], 'button' => $button]);
        $this->box($pdf, 0, $closingTop, self::PAGE_WIDTH_PT, self::CLOSING_BAND_PT, 0, self::NAVY);
        $this->widenTrackButton($pdf, $url, $button);

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * The sections in order, as ['name' => html].
     *
     * @param  array<string, mixed>  $card
     * @return array<string, string>
     */
    protected function parts(array $card): array
    {
        $shared = [
            'card' => $card,
            'columnPt' => self::COLUMN_PT,
            'paddingPt' => self::COLUMN_PADDING_PT,
            'buttonPt' => self::BUTTON_HEIGHT_PT,
            'headPt' => self::ITEMS_HEAD_PT,
            'noteWidthPt' => self::NOTE_WIDTH_PT,
            'totalsWidthPt' => self::TOTALS_WIDTH_PT,
            'duePt' => self::DUE_HEIGHT_PT,
            'trackHref' => self::BUTTON_PLACEHOLDER,
        ];
        $due = collect($card['totals'])->firstWhere('key', 'due');
        $parts = [
            'header' => view('orders.summary-card-pdf.header', $shared + ['logo' => $this->logo($card['logo'] ?? null)])->render(),
            'details' => view('orders.summary-card-pdf.details', $shared)->render(),
        ];

        if ($card['items'] !== []) {
            $parts['items'] = view('orders.summary-card-pdf.items', $shared)->render();
        }

        $parts['totals'] = view('orders.summary-card-pdf.totals', $shared)->render();

        if ($due) {
            $parts['due'] = view('orders.summary-card-pdf.due', $shared + ['due' => $due])->render();
        }

        $parts['footer'] = view('orders.summary-card-pdf.footer', $shared)->render();

        return $parts;
    }

    /**
     * Writes the sections one under the other. With a $plan (from the first pass) each section's rounded boxes are
     * drawn first, so the text lands on top of them. Returns where each section started and ended and where the last
     * one ended, all in mm.
     *
     * @param  array<string, string>  $parts
     * @param  array{dueColor: string, hasNote: bool}  $context
     * @param  array{sections: array<string, array{0: float, 1: float}>, button: ?float}|null  $plan
     * @return array{sections: array<string, array{0: float, 1: float}>, end: float}
     */
    protected function write(Mpdf $pdf, array $parts, array $context, ?array $plan): array
    {
        $sections = [];

        foreach ($parts as $name => $html) {
            if ($sections !== []) {
                $pdf->SetY($pdf->y + $this->gap($name) * self::MM_PER_PT);
            }

            $start = $pdf->y;

            if ($plan !== null) {
                $this->shapes($pdf, $name, $start, $plan['sections'][$name][1], $plan['button'], $context);
            }

            $pdf->WriteHTML($html, HTMLParserMode::HTML_BODY);
            $sections[$name] = [$start, $pdf->y];
        }

        return ['sections' => $sections, 'end' => $pdf->y];
    }

    /** The rounded boxes behind one section. $start and $end are in mm. */
    protected function shapes(Mpdf $pdf, string $name, float $start, float $end, ?float $buttonCenterPt, array $context): void
    {
        $top = $start / self::MM_PER_PT;
        $height = ($end - $start) / self::MM_PER_PT;

        switch ($name) {
            case 'details':
                $this->box($pdf, self::SIDE_PT, $top, self::COLUMN_PT, $height, 9, self::SOFT, self::LINE);
                $this->box($pdf, self::SIDE_PT + self::COLUMN_PT + self::GAP_PT, $top, self::COLUMN_PT, $height, 9, self::SOFT, self::LINE);

                if ($buttonCenterPt !== null) {
                    [$x, $buttonTop, $buttonWidth, $buttonHeight] = $this->buttonBox($buttonCenterPt);
                    $this->box($pdf, $x, $buttonTop, $buttonWidth, $buttonHeight, $buttonHeight / 2, self::ACCENT);
                }

                break;

            case 'items':
                $this->box($pdf, self::SIDE_PT, $top, self::PAGE_WIDTH_PT - 2 * self::SIDE_PT, self::ITEMS_HEAD_PT, 7, self::NAVY);

                break;

            case 'totals':
                if ($context['hasNote']) {
                    $this->box($pdf, self::SIDE_PT, $top, self::NOTE_WIDTH_PT, $height, 9, self::SOFT, self::LINE);
                }

                break;

            case 'due':
                $this->box($pdf, self::PAGE_WIDTH_PT - self::SIDE_PT - self::TOTALS_WIDTH_PT, $top, self::TOTALS_WIDTH_PT, self::DUE_HEIGHT_PT, 9, $context['dueColor']);

                break;
        }
    }

    /**
     * The tracking button: x, top, width, height in points (top measured from the top of the page).
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    protected function buttonBox(float $centerTopPt): array
    {
        return [
            self::SIDE_PT + self::COLUMN_PADDING_PT / 2,
            $centerTopPt - self::BUTTON_HEIGHT_PT / 2,
            self::COLUMN_PT - self::COLUMN_PADDING_PT,
            self::BUTTON_HEIGHT_PT,
        ];
    }

    /** Where the middle of the button's words is, from the top of the page in points (read from its link). */
    protected function buttonCenter(Mpdf $pdf): ?float
    {
        foreach ($pdf->PageLinks[1] ?? [] as [$x, $top, $w, $h, $link]) {
            if ($link === self::BUTTON_PLACEHOLDER) {
                return $pdf->hPt - $top + $h / 2;
            }
        }

        return null;
    }

    /**
     * mPDF puts a link over the words of a link only. The tracking button is a pill with the words in its middle, so
     * the link is replaced by one the size of the whole button (a tap anywhere on the button opens the courier's
     * tracking page).
     */
    protected function widenTrackButton(Mpdf $pdf, string $url, ?float $centerTopPt): void
    {
        if ($url === '' || $centerTopPt === null || empty($pdf->PageLinks[1])) {
            return;
        }

        [$x, $top, $width, $height] = $this->buttonBox($centerTopPt);

        foreach ($pdf->PageLinks[1] as $index => [, , , , $link]) {
            if ($link === self::BUTTON_PLACEHOLDER) {
                // mPDF keeps a link as [left, top edge counted from the page bottom, width, height, target], in points.
                $pdf->PageLinks[1][$index] = [$x, $pdf->hPt - $top, $width, $height, $this->asciiUrl($url)];
            }
        }
    }

    /** Only printable ASCII goes into a PDF link: anything else (a space, Bangla) is percent-encoded. */
    protected function asciiUrl(string $value): string
    {
        return (string) preg_replace_callback('/[^\x21-\x7E]/', fn (array $match): string => rawurlencode($match[0]), $value);
    }

    /** A filled (and optionally outlined) rounded box; all sizes in points, $top from the top of the page. */
    protected function box(Mpdf $pdf, float $x, float $top, float $width, float $height, float $r, ?string $fill = null, ?string $stroke = null): void
    {
        [$fr, $fg, $fb] = $this->rgb($fill ?? '#ffffff');
        $pdf->SetFillColor($fr, $fg, $fb);

        if ($stroke !== null) {
            [$sr, $sg, $sb] = $this->rgb($stroke);
            $pdf->SetDrawColor($sr, $sg, $sb);
            $pdf->SetLineWidth(1 * self::MM_PER_PT);
        }

        $mm = fn (float $pt): float => $pt * self::MM_PER_PT;
        $style = $stroke !== null ? 'DF' : 'F';

        if ($r > 0) {
            $pdf->RoundedRect($mm($x), $mm($top), $mm($width), $mm($height), $mm($r), $style);
        } else {
            $pdf->Rect($mm($x), $mm($top), $mm($width), $mm($height), $style);
        }
    }

    /** @return array{0: int, 1: int, 2: int} */
    protected function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    protected function gap(string $section): float
    {
        return (float) (self::GAPS_PT[$section] ?? 0);
    }

    protected function mpdf(float $heightMm, string $css): Mpdf
    {
        $defaults = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => [round(self::PAGE_WIDTH_PT * self::MM_PER_PT, 3), round($heightMm, 3)],
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
            'margin_header' => 0, 'margin_footer' => 0,
            'tempDir' => $this->tempDirectory(),
            'fontDir' => array_merge($defaults['fontDir'], [dirname($this->fontFile('Regular'))]),
            'fontdata' => $fonts['fontdata'] + [
                // useOTL: the font's own OpenType rules join the Bangla letters.
                'anekbangla' => ['R' => 'AnekBangla-Regular.ttf', 'B' => 'AnekBangla-Bold.ttf', 'useOTL' => 0xFF],
            ],
            'default_font' => 'anekbangla',
            'default_font_size' => 10,
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'useSubstitutions' => false,
            'showImageErrors' => false,
            'shrink_tables_to_fit' => 0,
        ]);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle('Order summary');
        $pdf->SetCreator('Business Dashboard');
        $pdf->AddPage();
        $pdf->WriteHTML('<style>'.$css.'</style>', HTMLParserMode::HEADER_CSS);

        return $pdf;
    }

    /**
     * The logo scaled to fit its box, in points.
     *
     * @return array{src: string, w: float, h: float}|null
     */
    protected function logo(mixed $dataUri): ?array
    {
        if (! is_string($dataUri) || ! str_contains($dataUri, 'base64,')) {
            return null;
        }

        $size = @getimagesizefromstring((string) base64_decode(substr($dataUri, strpos($dataUri, 'base64,') + 7)));

        if (! $size || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        $scale = min(self::LOGO_WIDTH_PT / $size[0], self::LOGO_HEIGHT_PT / $size[1]);

        return ['src' => $dataUri, 'w' => round($size[0] * $scale, 1), 'h' => round($size[1] * $scale, 1)];
    }

    protected function fontFile(string $weight): string
    {
        return resource_path('fonts/anek-bangla/AnekBangla-'.$weight.'.ttf');
    }

    protected function tempDirectory(): string
    {
        return storage_path('framework/cache/mpdf');
    }

    protected function prepareTempDirectory(): bool
    {
        $directory = $this->tempDirectory();

        if (! is_dir($directory)) {
            File::ensureDirectoryExists($directory);
        }

        return is_dir($directory) && is_writable($directory);
    }
}
