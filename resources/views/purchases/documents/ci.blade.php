{{-- Commercial Invoice — laid out like the supplier's own CI (owner's sample COMMERCIAL INVOICE 1010-8MC, Letter paper).
     Every figure and wording comes from the purchase, the supplier, the company or Company Settings > Purchase Documents. --}}
@php
    $up = fn ($value): string => mb_strtoupper(trim((string) $value));
    $lines = fn ($value): string => nl2br(e(strtr(trim((string) $value), ['，' => ', ', '、' => ', ', '。' => '. ', '：' => ': ', '；' => '; '])));
    $plain = fn ($number): string => rtrim(rtrim(number_format((float) $number, 2, '.', ''), '0'), '.');
    $money = fn ($number): string => number_format((float) $number, 2, '.', '');

    $dateFormat = $company['date_format'] ?? 'd M Y';
    $items = $purchase->items;
    $supplierName = $supplier?->company_name ?: $supplier?->name;
    $units = $items->map(fn ($item) => $up($item->product?->unit ?: 'pcs'))->unique();
    $totalUnit = $units->count() === 1 ? $units->first() : '';
    $contact = collect([
        $supplier?->phone ? 'Tel:'.$supplier->phone : null,
        $supplier?->email ? 'Email: '.$supplier->email : null,
    ])->filter()->implode(' ,');
    $numbered = fn (string $text) => collect(preg_split('/\R/', $text))->map(fn ($line) => trim($line))->filter();
    $terms = $numbered($purchase->termsConditionsText());
    $closing = $numbered($purchase->ciFooterClausesText());
    $beneficiary = $supplier?->bank_account_name ?: $supplierName;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $purchase->ci_number ?? $purchase->purchase_number }}</title>
    <style>
        @page { margin: 12pt 53pt 20pt 28pt; }
        body { color: #000; font-family: 'Times New Roman', Times, serif; font-size: 8.6pt; line-height: 9.8pt; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        td, th { padding: 0; vertical-align: top; }
        .bold { font-weight: bold; }
        .head { margin-right: -10pt; text-align: center; }
        .head .name { color: #FF0000; font-size: 10pt; line-height: 12pt; }
        .head .title { color: #6F2F9F; font-size: 10pt; font-weight: bold; line-height: 11pt; margin-top: 1pt; }
        .rule { border-top: 0.5pt solid #000; margin-right: -10pt; }
        .goods th, .goods td { border: 1pt solid #000; }
        .goods th { background: #EEECE1; font-size: 8.4pt; font-weight: bold; height: 34.5pt; line-height: 10pt; text-align: center; vertical-align: middle; }
        .goods td { background: #EEECE1; font-size: 11pt; line-height: 12.65pt; text-align: center; vertical-align: middle; }
        .goods .item td { height: 90pt; }
        .goods .widths td { border: 0; font-size: 0; height: 0; line-height: 0; padding: 0; }
        .figures td { border: 1.4pt solid #808080; font-size: 8pt; font-weight: bold; line-height: 10pt; text-align: center; vertical-align: middle; }
        .clauses { font-size: 7.8pt; line-height: 9.7pt; }
        .bank { font-size: 12pt; line-height: 13.8pt; }
        .bank .sub { font-size: 10pt; line-height: 11.5pt; margin-left: 5pt; }
        .sign { margin-top: 14pt; page-break-inside: avoid; }
        .sign img { max-height: 60pt; max-width: 175pt; }
    </style>
</head>
<body>
    <div class="head">
        <div class="name">{{ $supplierName }}</div>
        @if (filled($supplier?->address))
            <div>ADDRESS: {!! $lines($up($supplier->address)) !!}@if ($contact !== '') &nbsp;{{ $contact }}@endif</div>
        @elseif ($contact !== '')
            <div>{{ $contact }}</div>
        @endif
        <div class="title">COMMERCIAL INVOICE</div>
    </div>
    <div class="rule"></div>

    <table style="margin-top: 0.8pt;">
        <tr>
            <td style="width: 42.4%;">
                <div style="margin-left: 20pt; font-size: 8.5pt; line-height: 10pt;">TO: {{ $up($companyRecord?->name) }}</div>
                <div style="margin: -3pt 0 0 33pt; font-size: 6pt; line-height: 12pt;">
                    {!! $lines($up($companyRecord?->address)) !!}
                    @if ($companyRecord?->email)<br>EMAIL: {{ $up($companyRecord->email) }}@endif
                </div>
                <div style="margin-left: 33pt; font-size: 8pt; line-height: 11pt;">
                    @if ($companyRecord?->phone)PHONE: {{ $companyRecord->phone }}<br>@endif
                    <strong>
                        @if ($companyRecord?->bin_number)BIN NO: {{ $companyRecord->bin_number }}<br>@endif
                        @if ($companyRecord?->irc_number)IRC: {{ $companyRecord->irc_number }}<br>@endif
                        @if ($purchase->lc_number)LC NO: {{ $purchase->lc_number }}@if ($purchase->lc_date) &nbsp;DATE: {{ $purchase->lc_date->format($dateFormat) }}@endif @endif
                    </strong>
                </div>
            </td>
            <td style="font-size: 8.5pt; line-height: 11.1pt; padding-top: 4.5pt;">
                CI NO:{{ $purchase->ci_number ?? '-' }}, DATE: {{ optional($purchase->ci_date)->format($dateFormat) ?? '-' }}<br>
                @if (filled($purchase->payment_method_summary))PAYMENT: {{ $up($purchase->payment_method_summary) }}<br>@endif
                @if (filled($purchase->port_of_discharge))DESTINATION - {{ $up($purchase->port_of_discharge) }}<br>@endif
                @if (filled($purchase->delivery_terms))DELIVERY TERMS {{ $up($purchase->delivery_terms) }}<br>@endif
                @if (filled($purchase->pi_number))PI NO: {{ $purchase->pi_number }}@if ($purchase->pi_date), DATE: {{ $purchase->pi_date->format('Y.m.d') }}@endif @endif
            </td>
        </tr>
    </table>

    <div style="font-size: 10pt; line-height: 11pt; margin: 0 0 1.5pt 2pt;">LOADING PORT- {{ $up($purchase->port_of_loading) ?: '-' }}</div>

    <table class="goods" style="table-layout: fixed;">
        <thead>
            <tr class="widths">
                <td style="width: 6.1%;"></td><td style="width: 36%;"></td><td style="width: 11.9%;"></td><td style="width: 6.9%;"></td>
                <td style="width: 5.2%;"></td><td style="width: 11.8%;"></td><td style="width: 22.1%;"></td>
            </tr>
            <tr>
                <th>SL.NO</th>
                <th>DESCRIPTION OF GOODS -<br>{{ $purchase->ciGoodsHeadingText() }}</th>
                <th>H.S CODE NO.</th>
                <th>QTY</th>
                <th>UNIT</th>
                <th>PER UNIT<br>PRICE USD</th>
                <th>AMOUNT<br>(USD)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $index => $item)
                <tr class="item">
                    <td style="font-size: 8pt; vertical-align: top; padding-top: 4pt;">{{ $index + 1 }}</td>
                    <td class="bold" style="font-size: 11pt; padding: 0 18pt; vertical-align: top;">
                        {{ $item->product?->name }}
                        @if (filled($item->spec_note))<br>{!! $lines($item->spec_note) !!}@endif
                    </td>
                    <td style="font-family: Helvetica, Arial, sans-serif; font-size: 8pt;">{{ $item->hs_code ?: $item->product?->hs_code ?: '-' }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td style="text-align: left;">{{ $up($item->product?->unit ?: 'pcs') }}</td>
                    <td>{{ $plain($item->fob_unit_price_usd) }}</td>
                    <td style="text-align: right;">{{ $money((int) $item->quantity * (float) $item->fob_unit_price_usd) }}</td>
                </tr>
            @endforeach
            <tr>
                <td style="height: 21pt;"></td>
                <td></td>
                <td></td>
                <td style="font-size: 8pt; vertical-align: top; padding-top: 1pt;">{{ $purchase->totalQuantity() }}</td>
                <td style="text-align: left; vertical-align: top;">{{ $totalUnit }}</td>
                <td class="bold" style="text-align: right; padding-right: 6pt; vertical-align: bottom;">TOTAL</td>
                <td class="bold" style="text-align: right; vertical-align: bottom;">{{ $money($purchase->fobTotalUsd()) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="bold" style="font-size: 8pt; line-height: 10pt; margin: 4pt 0 0 3pt;">SAY USD$ : {{ \App\Support\NumberToWords::sayAmount($purchase->cfrTotalUsd()) }}</div>

    <table style="table-layout: fixed; margin-top: 0;">
        <tr>
            <td style="width: 54%;">
                <div class="bold" style="font-size: 12pt; line-height: 13pt; margin-left: -9pt;">Terms &amp; Conditions:</div>
                <div class="clauses" style="margin: 7pt 0 0 2.4pt;">
                    @foreach ($terms as $term)
                        @if (preg_match('/^(\d+\.)\s*(.*)$/u', $term, $m))
                            <div><span style="font-size: 6.4pt;">{{ $m[1] }}&nbsp;</span>{{ $m[2] }}</div>
                        @else
                            <div>{{ $term }}</div>
                        @endif
                    @endforeach
                </div>
            </td>
            <td style="padding-top: 1pt;">
                <table class="figures" style="width: 97%;">
                    <tr><td style="width: 55%; height: 10pt;">TOTAL AMOUNT FOB USD=</td><td style="font-size: 8.9pt;">{{ $money($purchase->fobTotalUsd()) }}</td></tr>
                    <tr><td style="height: 10pt;">FREIGHT CHARGE USD=</td><td style="font-size: 8.9pt;">{{ $money($purchase->freight_usd) }}</td></tr>
                    <tr><td style="height: 10pt;">TOTAL CFR {{ $up(trim(explode(',', (string) $purchase->port_of_discharge)[0])) }}</td><td style="font-size: 8.9pt;">{{ $money($purchase->cfrTotalUsd()) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="bank" style="margin-top: 20pt;">
        <div class="bold" style="font-size: 8pt; line-height: 9pt; margin-left: -9pt;">BANK DETAIL</div>
        <div style="font-size: 11pt; line-height: 12pt;">BANK NAME: {{ $beneficiary }}</div>
        @if (filled($supplier?->address))
            <div class="sub">BENEFICIARY BANK ADD:{!! $lines($up($supplier->address)) !!}</div>
        @endif
        <div style="margin-top: 18pt;">ACCOUNT NAME:@if (filled($supplier?->bank_account_name)) {{ $supplier->bank_account_name }}@endif</div>
        @if (filled($supplier?->bank_name))
            <div class="sub">ADVISING BANK: {{ $supplier->bank_name }}</div>
        @endif
        @if (filled($supplier?->bank_address))<div>{!! $lines($supplier->bank_address) !!}</div>@endif
        @if (filled($supplier?->bank_account_number))
            <div>ACCOUNT NUMBER:</div>
            <div class="bold" style="color: #FF0000; font-size: 10pt; line-height: 12pt; margin-left: 8pt;">{{ $supplier->bank_account_number }}</div>
        @endif
        @if (filled($supplier?->bank_swift_code))
            <div class="sub" style="font-size: 12pt; line-height: 13.8pt;">SWIFT/BIC CODE: <strong style="font-size: 9.5pt;">{{ $supplier->bank_swift_code }}</strong></div>
        @endif
        @if (filled($supplier?->bank_extra_note))
            <div class="sub" style="font-size: 12pt; line-height: 13.8pt;">{{ $supplier->bank_extra_note }}</div>
        @endif
        @if (filled($supplier?->country))
            <div style="font-size: 11pt; margin-top: 11pt;">COUNTRY/REGION:{{ $up($supplier->country) }}</div>
        @endif
    </div>

    @if ($closing->isNotEmpty())
        <div class="clauses" style="margin: 2pt 0 0 5pt;">
            @foreach ($closing as $clause)
                <div>{{ $clause }}</div>
            @endforeach
        </div>
    @endif

    @if ($supplierSignaturePath)
        <table class="sign">
            <tr>
                <td style="width: 60%;"></td>
                <td><img src="{{ $supplierSignaturePath }}" alt="Seal"></td>
            </tr>
        </table>
    @endif
</body>
</html>
