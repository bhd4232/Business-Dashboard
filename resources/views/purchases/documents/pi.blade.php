{{-- Proforma Invoice — laid out like the supplier's own PI (owner's sample PI NO.CBMA-HK-11082026, Letter paper).
     Every figure and wording comes from the purchase, the supplier, the company or Company Settings > Purchase Documents. --}}
@php
    $up = fn ($value): string => mb_strtoupper(trim((string) $value));
    $lines = fn ($value): string => nl2br(e(strtr(trim((string) $value), ['，' => ', ', '、' => ', ', '。' => '. ', '：' => ': ', '；' => '; '])));
    // Prices print as typed (3543.75, 28350); only the totals carry two decimals, as on the sample.
    $plain = fn ($number): string => rtrim(rtrim(number_format((float) $number, 2, '.', ''), '0'), '.');
    $money = fn ($number): string => number_format((float) $number, 2, '.', '');

    $items = $purchase->items;
    $supplierName = $supplier?->company_name ?: $supplier?->name;
    $units = $items->map(fn ($item) => $up($item->product?->unit ?: 'pcs'))->unique();
    $totalUnit = $units->count() === 1 ? $units->first() : '';
    $contact = collect([
        $supplier?->phone ? 'Tel:'.$supplier->phone : null,
        $supplier?->email ? 'Email: '.$supplier->email : null,
    ])->filter()->implode(' ,');
    $terms = collect(preg_split('/\R/', $purchase->piTermsText()))->map(fn ($line) => trim($line))->filter();
    $bankAccountName = $supplier?->bank_account_name ?: $supplierName;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $purchase->pi_number ?? $purchase->purchase_number }}</title>
    <style>
        @page { margin: 36pt 37pt 24pt 33pt; }
        body { color: #000; font-family: 'Times New Roman', Times, serif; font-size: 8.2pt; line-height: 10.6pt; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        td, th { padding: 0; vertical-align: top; }
        .bold { font-weight: bold; }
        .center { text-align: center; }
        .right { text-align: right; }
        .band { background: #B8CCE4; color: #FF0000; font-size: 12.3pt; font-weight: bold; height: 15.5pt; line-height: 15.5pt; text-align: center; }
        .address { color: #FF0000; font-size: 8.3pt; margin-top: 4.5pt; text-align: center; }
        .contact { color: #0000FF; font-family: Helvetica, Arial, sans-serif; font-size: 6.8pt; margin-top: 7.6pt; text-align: center; text-decoration: underline; }
        .title { color: #7030A0; font-size: 9.7pt; font-weight: bold; margin-top: 3.7pt; text-align: center; text-decoration: underline; }
        .link { color: #0000FF; font-family: Helvetica, Arial, sans-serif; font-size: 6.7pt; font-weight: bold; line-height: 10pt; text-decoration: underline; }
        .goods th, .goods td { border: 0.75pt solid #000; }
        .goods th { background: #B8CCE4; font-size: 8.2pt; font-weight: bold; height: 27pt; text-align: center; vertical-align: middle; }
        .goods td { font-weight: bold; text-align: center; vertical-align: middle; }
        .goods .item td { height: 80pt; }
        .goods .widths td { border: 0; font-size: 0; height: 0; line-height: 0; padding: 0; }
        .goods .total td { background: #B8CCE4; height: 13pt; }
        .goods .total td.price { background: #C5D9F1; }
        .terms-title { font-size: 9.6pt; font-weight: bold; line-height: 12pt; }
        .figures td { font-weight: bold; padding: 0 3pt 0 0; text-align: right; }
        .declaration { border-bottom: 0.75pt solid #000; border-left: 0.75pt solid #000; font-family: Helvetica, Arial, sans-serif; font-size: 6.4pt; line-height: 10.6pt; margin-top: 0.6pt; padding-left: 1pt; width: 344pt; }
        .declaration div { width: 205pt; }
        .bank { font-size: 9.6pt; line-height: 12pt; }
        .red { color: #FF0000; font-weight: bold; }
        .sign { margin-top: 22pt; page-break-inside: avoid; }
        .sign img { max-height: 60pt; width: 175pt; }
        .authorised { font-family: Helvetica, Arial, sans-serif; font-size: 6.8pt; }
    </style>
</head>
<body>
    <div class="band">{{ $supplierName }}</div>

    @if (filled($supplier?->address))
        <div class="address">ADDRESS: {!! $lines($up($supplier->address)) !!}</div>
    @endif
    @if ($contact !== '')
        <div class="contact">{{ $contact }}</div>
    @endif

    <div class="title">PROFORMA INVOICE</div>

    <table style="margin-top: 10.2pt;">
        <tr>
            <td style="width: 64%;">
                <table>
                    <tr>
                        <td class="bold" style="width: 18pt; padding-left: 15pt;">TO:</td>
                        <td class="bold">
                            {{ $up($companyRecord?->name) }}<br>
                            {!! $lines($up($companyRecord?->address)) !!}
                            @if ($companyRecord?->bin_number)<br>BIN- {{ $companyRecord->bin_number }}@endif
                            @if ($companyRecord?->irc_number)<br>IRC-{{ $companyRecord->irc_number }}@endif
                            @if ($companyRecord?->email)<div class="link">EMAIL-{{ $up($companyRecord->email) }}</div>@endif
                            @if ($companyRecord?->phone)<div class="link">PHONE: {{ $companyRecord->phone }}</div>@endif
                        </td>
                    </tr>
                </table>
            </td>
            <td class="bold">
                PI NO.: {{ $purchase->pi_number ?? '-' }}<br>
                DATE: {{ optional($purchase->pi_date)->format('Y.m.d') ?? '-' }}<br>
                @if (filled($purchase->payment_method_summary))PAYMENT: {{ $up($purchase->payment_method_summary) }}<br>@endif
                @if (filled($purchase->delivery_terms))PRICE TERM: {{ $up($purchase->delivery_terms) }}@endif
            </td>
        </tr>
    </table>

    <div class="bold" style="margin: 1.2pt 0 0 33pt;">
        LOADING PORT-FROM {{ $up($purchase->port_of_loading) ?: '-' }} TO {{ $up($purchase->port_of_discharge) ?: '-' }}
    </div>
    @if (filled($purchase->piEndUseText()))
        <div class="bold" style="margin: 1pt 0 0.3pt 33pt;">{{ $purchase->piEndUseText() }}</div>
    @else
        <div style="height: 1pt;"></div>
    @endif

    <table class="goods" style="table-layout: fixed;">
        <thead>
            <tr class="widths">
                <td style="width: 5.7%;"></td><td style="width: 38.9%;"></td><td style="width: 10.5%;"></td><td style="width: 8.7%;"></td>
                <td style="width: 8.2%;"></td><td style="width: 5%;"></td><td style="width: 13.3%;"></td><td style="width: 9.8%;"></td>
            </tr>
            <tr>
                <th>SL.NO</th>
                <th>DESCRIPTION OF GOODS<br>{{ $purchase->piGoodsHeadingText() }}</th>
                <th>H.S CODE<br>NO.</th>
                <th></th>
                <th colspan="2">QTY<br>PCS/KGS/SET</th>
                <th>PER UNIT PRICE<br>USD</th>
                <th>AMOUNT<br>(USD)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $index => $item)
                <tr class="item">
                    <td>{{ $index + 1 }}</td>
                    <td style="padding: 4pt 8pt;">
                        {{ $item->product?->name }}
                        @if (filled($item->spec_note))<br>{!! $lines($item->spec_note) !!}@endif
                    </td>
                    <td>{{ $item->hs_code ?: $item->product?->hs_code ?: '-' }}</td>
                    <td></td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ $up($item->product?->unit ?: 'pcs') }}</td>
                    <td style="text-align: left; padding-left: 10pt;">{{ $plain($item->fob_unit_price_usd) }}</td>
                    <td>{{ $plain((int) $item->quantity * (float) $item->fob_unit_price_usd) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td></td>
                <td>TOTAL=</td>
                <td></td>
                <td></td>
                <td>{{ $purchase->totalQuantity() }}</td>
                <td style="text-align: left; padding-left: 1pt;">{{ $totalUnit }}</td>
                <td class="price"></td>
                <td style="text-align: right; padding-right: 2pt;">{{ $money($purchase->fobTotalUsd()) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="bold" style="margin: 2pt 0 0 1.5pt;">SAY USD$ : {{ \App\Support\NumberToWords::sayAmount($purchase->cfrTotalUsd()) }}</div>

    <table style="margin-top: 15pt; table-layout: fixed;">
        <tr>
            <td style="width: 52.6%; padding-left: 1.5pt;">
                <div class="terms-title">TERMS &amp; CONDITIONS:</div>
                @foreach ($terms as $term)
                    <div>{{ $term }}</div>
                @endforeach
                @if (filled($purchase->piDeclarationText()))
                    <div class="bold">Declaration</div>
                    <div class="declaration"><div>{!! $lines($purchase->piDeclarationText()) !!}</div></div>
                @endif
            </td>
            <td>
                <table class="figures">
                    <tr><td style="width: 79%;">TOTAL AMOUNT FOB, USD =</td><td>{{ $money($purchase->fobTotalUsd()) }}</td></tr>
                    <tr><td><div style="border-bottom: 0.75pt solid #000; margin-left: 60pt; padding-right: 0;">FREIGHT CHARGE USD =</div></td><td style="border-bottom: 0.75pt solid #000;">{{ $money($purchase->freight_usd) }}</td></tr>
                    <tr><td style="white-space: nowrap;">TOTAL CFR&nbsp; {{ $up($purchase->port_of_discharge) }} USD =</td><td>{{ $money($purchase->cfrTotalUsd()) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="bank" style="margin: 1pt 0 0 1.5pt;">
        @if (filled($supplier?->bank_name))
            <div><strong>ADVISING BANK NAME:</strong> <span class="red">{{ $supplier->bank_name }}</span></div>
            @if (filled($supplier->bank_address))<div>{!! $lines($supplier->bank_address) !!}</div>@endif
        @endif
        @if (filled($supplier?->bank_swift_code))
            <div class="bold" style="margin-top: 8pt;">SWIFT BIC : {{ $supplier->bank_swift_code }}</div>
        @endif
        @if (filled($supplier?->bank_account_number))
            <div class="bold" style="font-size: 11.2pt; line-height: 14pt; margin-top: 8.6pt;">ACCOUNT NO: <span class="red">{{ $supplier->bank_account_number }}</span></div>
        @endif
        <div class="bold" style="margin-top: 13.6pt;">BENEFICIARY BANK: {{ $bankAccountName }}</div>
        @if (filled($supplier?->address))
            <div>BENEFICIARY BANK ADD:{!! $lines($supplier->address) !!}</div>
        @endif
    </div>

    <table class="sign">
        <tr>
            <td style="width: 70%; padding-left: 3pt;">
                @if ($companySignaturePath)
                    <img src="{{ $companySignaturePath }}" alt="Signature">
                @endif
            </td>
            <td style="vertical-align: bottom;">
                @if ($supplierSignaturePath)
                    <img src="{{ $supplierSignaturePath }}" alt="Seal" style="width: auto; max-width: 150pt;"><br>
                @endif
                <span class="authorised">AUTHORISED SIGNATURE</span>
            </td>
        </tr>
    </table>
</body>
</html>
