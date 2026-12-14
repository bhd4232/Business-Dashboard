<?php

namespace App\Ims\Warehouse;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Services\CompanySettingsService;
use App\Services\PurchaseWorkflowService;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;

/**
 * The letter to the bank made from an import's PI (owner 2026-12-13): "Request for Opening
 * Letter of Credit" when the import is paid by LC, "Request for Processing TT Payment" when it
 * is paid by TT. Wording as in the owner's two sample letters (Al-Arafah Islami Bank, 16 323 USD).
 * The bank is one of two (owner 2026-12-14): NCC Bank or Al-Arafah Islami Bank — no other bank.
 * The branch (address) is typed by hand, and a "Remember" tick keeps that branch, account and
 * margin for the next letter to the same bank in this company. Printed on the company's
 * letterhead, as PDF or Word (.docx). The choices are kept on the purchase
 * (`purchases.bank_letter`).
 */
class BankRequestLetter
{
    public const ROUTES = ['lc', 'tt'];

    /** The only two banks (owner 2026-12-14). The branch is typed by hand. */
    public const BANKS = [
        'ncc' => ['name' => 'NCC Bank Ltd', 'address' => ''],
        'al_arafah' => ['name' => 'Al-Arafah Islami Bank Ltd', 'address' => "New Elephant Road Br.\nDhaka."],
    ];

    public const FORMATS = ['pdf', 'docx'];

    public function __construct(
        protected PurchaseWorkflowService $workflow,
        protected CompanySettingsService $settings,
    ) {}

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'route' => ['required', 'string', Rule::in(self::ROUTES)],
            'bank' => ['required', 'string', Rule::in(array_keys(self::BANKS))],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'remember' => ['nullable', 'boolean'],
            'bank_address' => ['nullable', 'string', 'max:300'],
            'recipient' => ['nullable', 'string', 'max:150'],
            'letter_date' => ['nullable', 'date'],
            'margin_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'account_name' => ['nullable', 'string', 'max:150'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'goods' => ['nullable', 'string', 'max:200'],
            'hs_codes' => ['nullable', 'string', 'max:300'],
            'shipment_from' => ['nullable', 'string', 'max:150'],
            'country_of_origin' => ['nullable', 'string', 'max:100'],
            'part_shipment' => ['nullable', 'string', 'max:50'],
            'transshipment' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * What the app's letter form starts with: the banks, and this purchase's saved choices or
     * the last ones used with each bank in this company.
     *
     * @return array<string, mixed>
     */
    public function payload(Purchase $purchase): array
    {
        $purchase->loadMissing(['items.product', 'company']);
        $saved = (array) ($purchase->bank_letter ?? []);
        $route = $saved['route'] ?? app(ImportJourneyActions::class)->paymentRoute($purchase) ?? 'lc';
        $amount = round($purchase->cfrTotalUsd(), 2);

        $banks = [];
        foreach (array_keys(self::BANKS) as $key) {
            $last = $this->lastFor($purchase, $key);
            $banks[] = [
                'key' => $key,
                'name' => self::BANKS[$key]['name'],
                'address' => $last['bank_address'] ?? (self::BANKS[$key]['address'] ?? ''),
                'recipient' => $last['recipient'] ?? 'The Senior Vice President',
                'account_name' => $last['account_name'] ?? ($purchase->company?->name ?? ''),
                'account_number' => $last['account_number'] ?? '',
                'margin_percent' => isset($last['margin_percent']) ? (string) $last['margin_percent'] : '',
                'remembered' => $last !== [],
            ];
        }

        return [
            'route' => $route,
            'banks' => $banks,
            'amount_usd' => number_format($amount, 2, '.', ''),
            'ready' => $amount > 0,
            'made' => $saved !== [],
            'missing_reason' => $amount > 0 ? null : __('Add the USD price of each item first (PI details).'),
            // This purchase's own last letter first, else what the PI says.
            'defaults' => [
                'bank' => isset(self::BANKS[$saved['bank'] ?? '']) ? $saved['bank'] : 'al_arafah',
                'remember' => (bool) ($saved['remember'] ?? true),
                'letter_date' => now()->toDateString(),
                'goods' => ($saved['goods'] ?? null) ?: $this->defaultGoods($purchase),
                'hs_codes' => ($saved['hs_codes'] ?? null) ?: $this->defaultHsCodes($purchase),
                'shipment_from' => ($saved['shipment_from'] ?? null) ?: 'Any port Of '.($purchase->country_of_origin ?: 'China'),
                'country_of_origin' => ($saved['country_of_origin'] ?? null) ?: ($purchase->country_of_origin ?: 'China'),
                'part_shipment' => ($saved['part_shipment'] ?? null) ?: 'Allowed',
                'transshipment' => ($saved['transshipment'] ?? null) ?: 'Allowed',
            ],
        ];
    }

    /**
     * Makes the letter. Saves the choices on the purchase and gives the file.
     *
     * @param  array<string, mixed>  $data  validated by rules()
     * @return array{0: string, 1: string, 2: string} bytes, file name, mime
     */
    public function make(Purchase $purchase, array $data, string $format): array
    {
        $purchase->loadMissing(['items.product', 'supplier', 'company']);

        if (round($purchase->cfrTotalUsd(), 2) <= 0) {
            throw ValidationException::withMessages(['items' => __('Add the USD price of each item first (PI details).')]);
        }
        if (! $purchase->supplier) {
            throw ValidationException::withMessages(['supplier' => __('Add a supplier and at least one item first.')]);
        }
        if ($data['route'] === 'lc' && ! is_numeric($data['margin_percent'] ?? null)) {
            throw ValidationException::withMessages(['margin_percent' => __('Write the LC margin %.')]);
        }

        $this->workflow->ensureDocumentNumber($purchase, 'pi');
        $purchase->refresh()->loadMissing(['items.product', 'supplier', 'company']);

        $clean = collect($data)->only(array_keys($this->rules()))
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)
            ->all();
        // The bank's own name is fixed; only the branch is typed.
        $clean['bank_name'] = self::BANKS[$clean['bank']]['name'];
        $clean['remember'] = (bool) ($clean['remember'] ?? true);
        $purchase->forceFill(['bank_letter' => $clean])->saveQuietly();

        $letter = $this->content($purchase, $clean);
        $name = Str::slug(($clean['route'] === 'lc' ? 'LC Open Request Letter ' : 'TT Request Letter ').($purchase->pi_number ?: $purchase->purchase_number));

        return $format === 'docx'
            ? [$this->docx($purchase->company, $letter), $name.'.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
            : [$this->pdf($purchase->company, $letter), $name.'.pdf', 'application/pdf'];
    }

    /**
     * The letter as blocks shared by the PDF and the Word file.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function content(Purchase $purchase, array $d): array
    {
        $amount = round($purchase->cfrTotalUsd(), 2);
        $whole = fmod($amount, 1.0) == 0.0;
        $usdShort = $whole ? number_format($amount, 0) : number_format($amount, 2);
        $usdPlain = number_format($amount, 2, '.', '');
        $supplier = (string) ($purchase->supplier?->company_name ?: $purchase->supplier?->name);
        $pi = (string) $purchase->pi_number;
        $piDate = $purchase->pi_date ? CarbonImmutable::parse($purchase->pi_date)->format('Y.m.d') : '';
        $date = CarbonImmutable::parse($d['letter_date'] ?? now())->format('d/m/Y');
        $margin = rtrim(rtrim(number_format((float) ($d['margin_percent'] ?? 0), 2, '.', ''), '0'), '.');
        $accountName = (string) ($d['account_name'] ?? '');
        $accountNumber = (string) ($d['account_number'] ?? '');
        $goods = (string) ($d['goods'] ?? '') ?: $this->defaultGoods($purchase);
        $origin = (string) ($d['country_of_origin'] ?? '') ?: 'China';

        $details = [
            ['Shipment from', (string) ($d['shipment_from'] ?? '') ?: 'Any port Of '.$origin],
            ['H.S. Code', (string) ($d['hs_codes'] ?? '') ?: $this->defaultHsCodes($purchase)],
            ['Country of origin', $origin],
            ['Part shipment', (string) ($d['part_shipment'] ?? '') ?: 'Allowed'],
            ['Transshipment', (string) ($d['transshipment'] ?? '') ?: 'Allowed'],
        ];

        if ($d['route'] === 'lc') {
            $subject = "Request for Opening Letter of Credit (L/C) against of PI-{$pi} for USD {$usdShort} with {$margin}% Margin.";
            $body = [
                "I would like to request you to kindly open a Letter of Credit (L/C) amounting to USD {$usdShort} ({$this->words($amount)}) in favor of our supplier {$supplier} for import purposes with {$margin}% margin.",
            ];
            $after = [
                'I would be grateful if you would process the L/C opening as per bank rules and necessary formalities at your earliest convenience. I shall comply with all required documentation, margin deposit, charges and other banking formalities accordingly.',
                "Account Name: {$accountName}",
                "Account Number: {$accountNumber}",
                'Thank you for your kind cooperation.',
            ];
        } else {
            $company = (string) $purchase->company?->name;
            $subject = "Request for Processing TT Payment Against Proforma Invoice-NO.: {$pi} USD \${$usdPlain} For Importation of {$goods} from {$origin}";
            $body = [
                "We, {$company}, like to send a payment for Usd {$usdPlain} to {$supplier}, to import {$goods} from {$origin}. We have already deposited necessary amount in our A/C with you. We are enclosing proforma invoice PI NO: {$pi}".($piDate !== '' ? " Dtd.{$piDate}" : '')." for Usd {$usdPlain} issued by the exporter duly accepted by us and necessary relevant papers related to Adv Ftt payment for your kind information and necessary action.",
            ];
            $after = [
                "So, we, therefore kindly request you to send the Adv Ftt payment amount as per proforma invoice enclosed and debit our A/C Name: {$accountName}",
                "CD A/C no. {$accountNumber}",
                'Maintained with your bank for all necessary charges and margin.',
                'Your kind co-operation and assistance in this regard will be highly appreciated.',
            ];
        }

        return [
            'date' => $date,
            'to' => array_values(array_filter([
                (string) ($d['recipient'] ?? '') ?: 'The Senior Vice President',
                (string) $d['bank_name'],
                ...preg_split('/\R/', (string) ($d['bank_address'] ?? '')),
            ], fn ($line): bool => trim((string) $line) !== '')),
            'subject' => $subject,
            'greeting' => ['Muhtaram', 'Asslamu alaikum'],
            'body' => $body,
            'details' => $details,
            'after' => $after,
            'closing' => ['Ma-assalam,', 'Yours Faithfully'],
            'company' => (string) $purchase->company?->name,
            'signatory_title' => (string) ($purchase->company?->signatory_title ?: ''),
        ];
    }

    protected function words(float $amount): string
    {
        $whole = (int) floor($amount);
        $cents = (int) round(($amount - $whole) * 100);

        return 'US Dollars '.NumberToWords::convert($whole).($cents > 0 ? ' And '.NumberToWords::convert($cents).' Cents' : '').' Only';
    }

    /** @param array<string, mixed> $letter */
    protected function pdf(?Company $company, array $letter): string
    {
        $previous = app()->getLocale();
        app()->setLocale('en');

        try {
            return Pdf::loadView('purchases.documents.bank-letter', [
                'letter' => $letter,
                'company' => $company,
                'letterheadPath' => $company ? $this->settings->documentImagePath($company->letterhead_path, $company) : null,
                'signaturePath' => $company ? $this->settings->documentImagePath($company->signature_path, $company) : null,
            ])->setPaper('a4')->output();
        } finally {
            app()->setLocale($previous);
        }
    }

    /** @param array<string, mixed> $letter */
    protected function docx(?Company $company, array $letter): string
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Times New Roman');
        $word->setDefaultFontSize(12);
        $section = $word->addSection([
            'marginTop' => Converter::cmToTwip(1.5), 'marginBottom' => Converter::cmToTwip(1.5),
            'marginLeft' => Converter::cmToTwip(2), 'marginRight' => Converter::cmToTwip(2),
        ]);
        $tight = ['spaceAfter' => 0];
        $para = ['spaceAfter' => 160, 'alignment' => 'both'];
        $temp = [];

        $letterhead = $this->localImage($company ? $this->settings->documentImagePath($company->letterhead_path, $company) : null, $temp);
        if ($letterhead !== null) {
            $section->addImage($letterhead, ['width' => Converter::cmToPoint(17), 'alignment' => 'center']);
        } elseif ($company) {
            $section->addText((string) $company->name, ['bold' => true, 'size' => 18], ['alignment' => 'center', 'spaceAfter' => 0]);
            if ($company->factory_address ?: $company->address) {
                $section->addText((string) ($company->factory_address ?: $company->address), ['size' => 10], ['alignment' => 'center', 'spaceAfter' => 0]);
            }
        }

        $section->addTextBreak();
        $section->addText('Date: '.$letter['date'], ['bold' => true], $para);
        $section->addText('To', [], $tight);
        foreach ($letter['to'] as $i => $line) {
            $section->addText($line, $i === 0 ? ['bold' => true] : [], $tight);
        }
        $section->addTextBreak();
        $section->addText('Subject: '.$letter['subject'], ['bold' => true], $para);
        foreach ($letter['greeting'] as $line) {
            $section->addText($line, [], $tight);
        }
        $section->addTextBreak();
        foreach ($letter['body'] as $line) {
            $section->addText($line, [], $para);
        }
        $section->addText('Please add following :', ['underline' => 'single', 'size' => 11], $tight);
        $table = $section->addTable(['cellMargin' => 20]);
        foreach ($letter['details'] as [$label, $value]) {
            $row = $table->addRow();
            $row->addCell(Converter::cmToTwip(4.5))->addText($label, [], $tight);
            $row->addCell(Converter::cmToTwip(12))->addText(': '.$value, ['bold' => $label === 'H.S. Code'], $tight);
        }
        $section->addTextBreak();
        foreach ($letter['after'] as $line) {
            $section->addText($line, [], ['spaceAfter' => 60, 'alignment' => 'both']);
        }
        $section->addTextBreak();
        $section->addText($letter['closing'][0], [], $tight);
        $section->addText($letter['closing'][1], ['bold' => true], $tight);
        $section->addText($letter['company'], ['bold' => true, 'size' => 10], $tight);
        $signature = $this->localImage($company ? $this->settings->documentImagePath($company->signature_path, $company) : null, $temp);
        if ($signature !== null) {
            $section->addImage($signature, ['height' => 45]);
        }
        if ($letter['signatory_title'] !== '') {
            $section->addText($letter['signatory_title'], [], $tight);
        }

        $file = tempnam(sys_get_temp_dir(), 'bank-letter-');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($file);

            return (string) file_get_contents($file);
        } finally {
            @unlink($file);
            foreach ($temp as $path) {
                @unlink($path);
            }
        }
    }

    /**
     * A file PhpWord can read: a local path as is, a data: URI written to a temp file.
     *
     * @param  list<string>  $temp
     */
    protected function localImage(?string $path, array &$temp): ?string
    {
        if (blank($path)) {
            return null;
        }
        if (str_starts_with($path, 'data:')) {
            $comma = strpos($path, ',');
            $bytes = $comma === false ? false : base64_decode(substr($path, $comma + 1), true);
            if ($bytes === false || @getimagesizefromstring($bytes) === false) {
                return null;
            }
            $file = tempnam(sys_get_temp_dir(), 'bank-letter-img-');
            file_put_contents($file, $bytes);
            $temp[] = $file;

            return $file;
        }

        return is_file($path) && @getimagesize($path) !== false ? $path : null;
    }

    /**
     * This purchase's own letter to that bank, else the last one in this company that was made
     * with "Remember" ticked (letters from before the tick existed count as remembered).
     */
    protected function lastFor(Purchase $purchase, string $bank): array
    {
        $own = (array) ($purchase->bank_letter ?? []);
        if (($own['bank'] ?? null) === $bank) {
            return $own;
        }

        $rows = Purchase::query()
            ->whereNotNull('bank_letter')
            ->whereKeyNot($purchase->getKey())
            ->latest('updated_at')
            ->limit(30)
            ->pluck('bank_letter');

        foreach ($rows as $row) {
            $row = is_array($row) ? $row : (array) json_decode((string) $row, true);
            if (($row['bank'] ?? null) === $bank && ($row['remember'] ?? true)) {
                return $row;
            }
        }

        return [];
    }

    protected function defaultGoods(Purchase $purchase): string
    {
        $lc = $purchase->lcFile?->goods_description;
        if (filled($lc)) {
            return (string) $lc;
        }

        $names = $purchase->items->map(fn (PurchaseItem $item): string => trim((string) $item->product?->name))->filter()->unique()->values();

        return match (true) {
            $names->isEmpty() => '',
            $names->count() <= 2 => $names->implode(', '),
            default => $names->first().'/Various items',
        };
    }

    protected function defaultHsCodes(Purchase $purchase): string
    {
        return $purchase->items
            ->map(fn (PurchaseItem $item): string => trim((string) ($item->hs_code ?: $item->product?->hs_code)))
            ->filter()->unique()->implode(', ');
    }
}
