<?php

namespace App\Ims\Warehouse;

use App\Models\Purchase;
use App\Services\CompanySettingsService;
use App\Support\MoneyFormatter;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;

/**
 * The Proforma Invoice as a Word (.docx) file (owner 2026-12-13): the same blocks as the ERP's
 * PI PDF (resources/views/purchases/documents/pi.blade.php), so it can be changed in Word before
 * it goes to the bank. English on purpose, like the PDF.
 */
class ProformaInvoiceDocx
{
    public function __construct(protected CompanySettingsService $settings) {}

    public function make(Purchase $purchase): string
    {
        $supplier = $purchase->supplier;
        $company = $purchase->company;
        $profile = $company ? $this->settings->profile($company) : [];
        $dateFormat = $profile['date_format'] ?? 'd M Y';
        $tight = ['spaceAfter' => 0];
        $border = ['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60];

        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(10);
        $section = $word->addSection([
            'marginTop' => Converter::cmToTwip(1.5), 'marginBottom' => Converter::cmToTwip(1.5),
            'marginLeft' => Converter::cmToTwip(1.8), 'marginRight' => Converter::cmToTwip(1.8),
        ]);

        $section->addText('PROFORMA INVOICE', ['bold' => true, 'size' => 15], ['alignment' => 'center', 'spaceAfter' => 160]);

        $head = $section->addTable();
        $row = $head->addRow();
        $left = $row->addCell(Converter::cmToTwip(9.5));
        $left->addText((string) ($supplier?->company_name ?: $supplier?->name), ['bold' => true, 'size' => 12], $tight);
        $left->addText('Address: '.$supplier?->address.($supplier?->country ? ', '.$supplier->country : ''), [], $tight);
        if ($supplier?->phone) {
            $left->addText('Tel: '.$supplier->phone, [], $tight);
        }
        $right = $row->addCell(Converter::cmToTwip(8));
        foreach ([
            'PI No.' => $purchase->pi_number ?: '-',
            'Date' => $purchase->pi_date?->format($dateFormat) ?? '-',
            'Port Of Loading' => $purchase->port_of_loading ?: '-',
            'Discharge Port' => $purchase->port_of_discharge ?: '-',
            'Delivery Terms' => $purchase->delivery_terms ?: '-',
            'Country Of Origin' => $purchase->country_of_origin ?: '-',
        ] as $label => $value) {
            $run = $right->addTextRun(['alignment' => 'right', 'spaceAfter' => 0]);
            $run->addText($label.': ', ['bold' => true]);
            $run->addText((string) $value);
        }

        $section->addTextBreak();
        $section->addText('Buyer:', ['bold' => true], $tight);
        foreach (array_filter([
            'TO: '.$company?->name,
            $company?->address,
            $company?->bin_number ? 'BIN: '.$company->bin_number : null,
            $company?->irc_number ? 'IRC: '.$company->irc_number : null,
            $company?->email ? 'Email: '.$company->email : null,
            $company?->phone ? 'Phone: '.$company->phone : null,
        ]) as $line) {
            $section->addText((string) $line, [], $tight);
        }

        $section->addTextBreak();
        $section->addText('The undersigned Sellers and Buyers have agreed to close the following transactions according to the terms and conditions stipulated below:', ['color' => '555555'], ['spaceAfter' => 120]);

        $widths = [1.0, 6.4, 2.4, 2.2, 2.6, 2.8];
        $table = $section->addTable($border);
        $row = $table->addRow();
        foreach (['SL', 'Item / Model', 'HS Code', 'QTY (PCS)', 'FOB Price (USD)', 'Amount (USD)'] as $i => $title) {
            $row->addCell(Converter::cmToTwip($widths[$i]), ['bgColor' => 'EEEEEE'])->addText($title, ['bold' => true], ['spaceAfter' => 0, 'alignment' => $i >= 3 ? 'right' : 'left']);
        }
        foreach ($purchase->items->values() as $index => $item) {
            $row = $table->addRow();
            $cells = [
                (string) ($index + 1),
                trim(($item->product?->name ?? '').($item->spec_note ? "\n".$item->spec_note : '')),
                (string) ($item->hs_code ?: $item->product?->hs_code ?: '-'),
                (string) $item->quantity,
                MoneyFormatter::number((float) $item->fob_unit_price_usd),
                MoneyFormatter::number((int) $item->quantity * (float) $item->fob_unit_price_usd),
            ];
            foreach ($cells as $i => $value) {
                $row->addCell(Converter::cmToTwip($widths[$i]))->addText($value, [], ['spaceAfter' => 0, 'alignment' => $i >= 3 ? 'right' : 'left']);
            }
        }
        if ($purchase->freight_usd) {
            $row = $table->addRow();
            $row->addCell(Converter::cmToTwip(array_sum(array_slice($widths, 0, 5))), ['gridSpan' => 5])->addText('Freight', [], $tight);
            $row->addCell(Converter::cmToTwip($widths[5]))->addText(MoneyFormatter::number((float) $purchase->freight_usd), [], ['spaceAfter' => 0, 'alignment' => 'right']);
        }
        $row = $table->addRow();
        $row->addCell(Converter::cmToTwip(array_sum(array_slice($widths, 0, 5))), ['gridSpan' => 5])->addText('TOTAL :', ['bold' => true], $tight);
        $row->addCell(Converter::cmToTwip($widths[5]))->addText(MoneyFormatter::number($purchase->cfrTotalUsd()), ['bold' => true], ['spaceAfter' => 0, 'alignment' => 'right']);

        $section->addTextBreak();
        $section->addText('In Word: '.$purchase->cfrAmountInWords(), [], ['spaceAfter' => 160]);

        $bank = $section->addTable();
        $row = $bank->addRow();
        $cell = $row->addCell(Converter::cmToTwip(8.7));
        $cell->addText('THE DETAIL OF BANK:', ['bold' => true], $tight);
        $cell->addText('ADD: '.$supplier?->address, [], $tight);
        $cell = $row->addCell(Converter::cmToTwip(8.7));
        foreach (array_filter([
            'BENEFICIARY: '.($supplier?->bank_account_name ?: $supplier?->company_name ?: $supplier?->name),
            "BENEFICIARY'S A/C NO.: ".($supplier?->bank_account_number ?: '-'),
            $supplier?->bank_name ?: '-',
            $supplier?->bank_address ? 'ADD: '.$supplier->bank_address : null,
            'SWIFT CODE: '.($supplier?->bank_swift_code ?: '-'),
            $supplier?->bank_extra_note,
        ]) as $line) {
            $cell->addText((string) $line, [], $tight);
        }

        $section->addTextBreak();
        $section->addText('Payment Terms:', ['bold' => true], $tight);
        foreach (preg_split('/\R/', (string) $purchase->paymentTermsText()) as $line) {
            $section->addText($line, [], $tight);
        }

        $section->addTextBreak(2);
        $sign = $section->addTable();
        $row = $sign->addRow();
        $buyer = $row->addCell(Converter::cmToTwip(8.7));
        $buyer->addText('The Buyer:', ['bold' => true], $tight);
        $buyer->addText((string) $company?->signatory_name, [], $tight);
        $buyer->addText((string) $company?->signatory_title, ['color' => '555555'], $tight);
        $seller = $row->addCell(Converter::cmToTwip(8.7));
        $seller->addText('The Seller:', ['bold' => true], $tight);
        $seller->addText((string) ($supplier?->company_name ?: $supplier?->name), [], $tight);

        $file = tempnam(sys_get_temp_dir(), 'pi-docx-');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($file);

            return (string) file_get_contents($file);
        } finally {
            @unlink($file);
        }
    }
}
