{{-- Packing List — laid out like the supplier's own PL (owner's sample PACKING LIST-8MC, A4 paper).
     Every figure and wording comes from the purchase, the supplier, the company or Company Settings > Purchase Documents. --}}
@php
    $up = fn ($value): string => mb_strtoupper(trim((string) $value));
    $lines = fn ($value): string => nl2br(e(strtr(trim((string) $value), ['，' => ', ', '、' => ', ', '。' => '. ', '：' => ': ', '；' => '; '])));
    $weight = fn ($number): string => rtrim(rtrim(number_format((float) $number, 3, '.', ''), '0'), '.');

    $dateFormat = $company['date_format'] ?? 'd M Y';
    $items = $purchase->items;
    $supplierName = $supplier?->company_name ?: $supplier?->name;
    $units = $items->map(fn ($item) => $up($item->product?->unit ?: 'pcs'))->unique();
    $unit = $units->count() === 1 ? $units->first() : 'QTY';
    $hsCodes = $items->map(fn ($item) => $item->hs_code ?: $item->product?->hs_code)->filter()->unique()->implode(', ');
    $bankBranch = $purchase->lcFile?->bank_branch;

    // The PI number and date at the end of the certification text are printed in bold, as on the sample.
    $note = e($purchase->plCertificationNoteText());
    if (filled($purchase->pi_number)) {
        $note = str_replace(e($purchase->pi_number), '<strong>'.e($purchase->pi_number).'</strong>', $note);
    }
    if ($purchase->pi_date) {
        $note = str_replace('DATE: '.$purchase->pi_date->format('Y.m.d'), '<strong>DATE: '.$purchase->pi_date->format('Y.m.d').'</strong>', $note);
    }
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $purchase->pl_number ?? $purchase->purchase_number }}</title>
    <style>
        @page { margin: 14.4pt 21.8pt 20pt 14.4pt; }
        body { color: #000; font-family: 'Times New Roman', Times, serif; font-size: 9.4pt; line-height: 12.15pt; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        td, th { padding: 0; vertical-align: top; }
        .bold { font-weight: bold; }
        .box { border: 1.5pt solid #000; height: 59pt; text-align: center; }
        .box .name { color: #FF0000; font-size: 10.3pt; font-weight: bold; line-height: 12pt; padding-top: 13.5pt; }
        .box .address { font-size: 9.4pt; font-weight: bold; line-height: 12pt; margin-top: 1pt; }
        .title { color: #7030A0; font-size: 15.5pt; font-weight: bold; line-height: 15pt; margin-top: 4.4pt; text-align: center; text-decoration: underline; }
        .goods th, .goods td { border: 1pt solid #000; font-size: 9.4pt; font-weight: bold; text-align: center; vertical-align: middle; }
        .goods th { height: 41pt; }
        .goods .item td { height: 116.8pt; }
        .goods .total td { height: 20pt; }
        .goods .widths td { border: 0; font-size: 0; height: 0; line-height: 0; padding: 0; }
        .sign img { max-height: 60pt; max-width: 175pt; }
    </style>
</head>
<body>
    <div class="box">
        <div class="name">{{ $supplierName }}</div>
        @if (filled($supplier?->address))
            <div class="address">ADDRESS: {!! $lines($supplier->address) !!}</div>
        @endif
    </div>

    <div class="title" style="width: 84%;">PACKING LIST</div>

    <table style="margin-top: 6.3pt;">
        <tr>
            <td style="width: 47.6%; padding-left: 2pt;">
                TO: {{ $up($companyRecord?->name) }}<br>
                {!! $lines($up($companyRecord?->address)) !!}
                @if ($companyRecord?->bin_number)<br>BIN NO: {{ $companyRecord->bin_number }}@endif
                @if ($companyRecord?->irc_number)<br>IRC NO: {{ $companyRecord->irc_number }}@endif
            </td>
            <td><div style="width: 214pt;">
                @if (filled($purchase->lc_number))LC NO:{{ $purchase->lc_number }}@if ($purchase->lc_date) DATE: {{ $purchase->lc_date->format($dateFormat) }}@endif<br>@endif
                CI NO.: {{ $purchase->ci_number ?? '-' }}, DATE: {{ optional($purchase->ci_date)->format($dateFormat) ?? '-' }}<br>
                @if (filled($purchase->payment_method_summary))PAYMENT: {{ $up($purchase->payment_method_summary) }}<br>@endif
                @if (filled($purchase->port_of_discharge))DESTINATION - {{ $up($purchase->port_of_discharge) }}<br>@endif
                @if (filled($purchase->delivery_terms))PRICE TERM: {{ $up($purchase->delivery_terms) }}<br>@endif
                PI NO.: {{ $purchase->pi_number ?? '-' }}<br>
                DATE: {{ optional($purchase->pi_date)->format('Y.m.d') ?? '-' }}
            </div></td>
        </tr>
    </table>

    <div style="font-size: 8.8pt; margin: 57pt 0 0 2pt;">FROM  {{ $up($purchase->port_of_loading) ?: '-' }} TO {{ $up($purchase->port_of_discharge) ?: '-' }}</div>

    <table class="goods" style="margin-top: 5pt; table-layout: fixed; width: 84%;">
        <thead>
            <tr class="widths">
                <td style="width: 8.7%;"></td><td style="width: 46.4%;"></td><td style="width: 12.6%;"></td>
                <td style="width: 13.9%;"></td><td style="width: 18.4%;"></td>
            </tr>
            <tr>
                <th style="text-align: left; vertical-align: top;">SL/NO</th>
                <th>DESCRIPTION OF GOODS</th>
                <th>{{ $unit }}</th>
                <th>T.N.W (KGS)</th>
                <th>T.G.W (KGS)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $index => $item)
                <tr class="item">
                    <td>{{ $index + 1 }}</td>
                    <td style="padding: 0 1pt;">
                        {{ $item->product?->name }}
                        @if (filled($item->spec_note))<br>{!! $lines($item->spec_note) !!}@endif
                    </td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ $item->net_weight_kg ? $weight($item->net_weight_kg) : '' }}</td>
                    <td>{{ $item->gross_weight_kg ? $weight($item->gross_weight_kg) : '' }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2" style="text-align: right; padding-right: 1pt;">TOTAL</td>
                <td>{{ $purchase->totalQuantity() }}</td>
                <td>{{ $weight($purchase->netWeightTotalKg()) }}</td>
                <td>{{ $weight($purchase->grossWeightTotalKg()) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="bold" style="font-size: 12.1pt; line-height: 14pt; margin: 2pt 0 0 3pt;">
        TOTAL : {{ $purchase->totalQuantity() }} {{ $unit === 'QTY' ? '' : $unit }}@if (filled($purchase->plTotalSuffixText())) {{ $purchase->plTotalSuffixText() }}@endif
    </div>

    <div style="margin: 9.2pt 0 0 2pt; width: 84%;">
        IMPORTER IRC NO: {{ $companyRecord?->irc_number ?: '-' }}, TIN NO:{{ $companyRecord?->tin_number ?: '-' }}, BIN NO: {{ $companyRecord?->bin_number ?: '-' }}, @if (filled($bankBranch))OF {{ $up($bankBranch) }}, @endif NET WEIGHT OF MERCHANDISE <strong>{{ $weight($purchase->netWeightTotalKg()) }}</strong>KGS AND GROSS WEIGHT OF MERCHANDISE <strong>{{ $weight($purchase->grossWeightTotalKg()) }}</strong> KGS @if ($hsCodes !== '')AND <strong>H.S CODE NO: {{ $hsCodes }}</strong>@endif
    </div>

    <div style="margin: 12.2pt 0 0 2pt; width: 84%;">{!! nl2br($note) !!}</div>

    @if ($companySignaturePath || $supplierSignaturePath)
        <table class="sign" style="margin-top: 50pt; page-break-inside: avoid; width: 84%;">
            <tr>
                <td style="padding-left: 41pt; width: 55%;">
                    @if ($companySignaturePath)<img src="{{ $companySignaturePath }}" alt="Signature">@endif
                </td>
                <td>
                    @if ($supplierSignaturePath)<img src="{{ $supplierSignaturePath }}" alt="Seal">@endif
                </td>
            </tr>
        </table>
    @endif
</body>
</html>
