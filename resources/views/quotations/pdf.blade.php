{{--
    The quotation as a branded PDF (QuotationPdfService, mPDF + Anek Bangla). Owner 2026-12-27: professional, with the
    company's own logo, e-mail, phone numbers and website built in. Every company detail comes from $brand (the
    company's settings); nothing about a company is written here. The Noor Solar quotation portal's own fields
    (typed customer, retail / wholesale, reference, required by, payment / delivery terms, a line without a product)
    print when they are filled.
--}}
@php
    $money = fn ($value): string => \App\Support\MoneyFormatter::number((float) $value);
    $currency = strtoupper((string) ($quotation->company?->currency ?: 'BDT'));
    $symbol = \App\Support\MoneyFormatter::symbol($currency);
    $color = $brand['color'];
    $fg = $brand['foreground'];
    $recipient = $quotation->customer ?? $quotation->lead;
    $recipientName = (string) ($quotation->recipientName() ?? '');
    $recipientPhone = (string) ($quotation->recipientPhone() ?? '');
    $recipientAddress = (string) ($quotation->customer_address ?: ($quotation->customer?->address ?? ''));
    $recipientEmail = (string) ($quotation->customer_email ?: ($recipient?->email ?? ''));
    $terms = array_values(array_filter([
        filled($quotation->payment_terms) ? 'Payment: '.$quotation->payment_terms : null,
        filled($quotation->delivery_terms) ? 'Delivery: '.$quotation->delivery_terms : null,
    ]));
    $noteText = trim(implode("\n\n", array_filter([(string) $quotation->note, (string) $quotation->notes])));
    $subtotal = (float) $quotation->items->sum('subtotal');
    $contact = array_values(array_filter([
        $brand['phone'] !== '' ? 'Phone: '.$brand['phone'] : null,
        $brand['hotline'] !== '' && $brand['hotline'] !== $brand['phone'] ? 'Hotline: '.$brand['hotline'] : null,
        $brand['email'] !== '' ? 'E-mail: '.$brand['email'] : null,
        $brand['website'] !== '' ? 'Web: '.$brand['website'] : null,
    ]));
    $footer = implode('  ·  ', array_values(array_filter([$brand['phone'] ?: $brand['hotline'], $brand['email'], $brand['website']])));
@endphp
<html>
<head>
<style>
    body { font-family: anekbangla; font-size: 9.5pt; color: #1f2937; }
    .muted { color: #6b7280; }
    .label { color: #6b7280; font-size: 7.5pt; letter-spacing: 1pt; }
    table.items { border-collapse: collapse; width: 100%; }
    table.items th { background-color: #f3f4f6; color: #374151; font-size: 8pt; padding: 7pt 6pt; text-align: left; border-bottom: 1.2pt solid {{ $color }}; }
    table.items td { padding: 7pt 6pt; border-bottom: 0.6pt solid #e5e7eb; vertical-align: top; }
    .num { text-align: right; }
    table.items th.num, table.items td.num { text-align: right; }
    .serial { font-size: 7.5pt; color: #4b5563; }
</style>
</head>
<body>
<htmlpagefooter name="qfooter">
    <table width="100%" style="border-top: 0.8pt solid #e5e7eb;">
        <tr>
            <td style="padding: 5pt 28pt 0 28pt; font-size: 7.5pt; color: #6b7280;">{{ $brand['name'] }}@if ($footer !== '') &nbsp;·&nbsp; {{ $footer }}@endif</td>
            <td style="padding: 5pt 28pt 0 0; font-size: 7.5pt; color: #6b7280; text-align: right; width: 80pt;">Page {PAGENO} of {nbpg}</td>
        </tr>
    </table>
</htmlpagefooter>
<sethtmlpagefooter name="qfooter" value="on" />

{{-- Letterhead: logo (or the name) left, contact lines right. --}}
<table width="100%">
    <tr>
        <td style="padding: 24pt 0 12pt 28pt; vertical-align: middle;">
            @if ($brand['logo'])
                <img src="{{ $brand['logo'] }}" style="max-height: 52pt; max-width: 220pt;">
                <div style="font-size: 12pt; font-weight: bold; color: #111827; padding-top: 4pt;">{{ $brand['name'] }}</div>
            @else
                <div style="font-size: 20pt; font-weight: bold; color: {{ $color }};">{{ $brand['name'] }}</div>
            @endif
            @if ($brand['address'] !== '')
                <div class="muted" style="font-size: 8.5pt; padding-top: 2pt;">{{ $brand['address'] }}</div>
            @endif
        </td>
        <td style="padding: 24pt 28pt 12pt 0; text-align: right; vertical-align: middle; width: 230pt;">
            @foreach ($contact as $line)
                <div style="font-size: 9pt; color: #374151; line-height: 13pt;">{{ $line }}</div>
            @endforeach
        </td>
    </tr>
</table>

{{-- Title band. --}}
<table width="100%" style="background-color: {{ $color }};">
    <tr>
        <td style="padding: 9pt 0 9pt 28pt; color: {{ $fg }}; font-size: 17pt; font-weight: bold; letter-spacing: 3pt;">QUOTATION</td>
        <td style="padding: 9pt 28pt 9pt 0; color: {{ $fg }}; font-size: 10.5pt; text-align: right;">No. <b>{{ $quotation->quotation_number }}</b></td>
    </tr>
</table>

{{-- Prepared for / details. --}}
<table width="100%" style="margin-top: 14pt;">
    <tr>
        <td style="padding: 0 10pt 0 28pt; vertical-align: top; width: 55%;">
            <div class="label">PREPARED FOR</div>
            <div style="font-size: 12pt; font-weight: bold; color: #111827; padding-top: 3pt;">{{ $recipientName !== '' ? $recipientName : '—' }}</div>
            @if (filled($quotation->customer_company))<div style="padding-top: 1pt;">{{ $quotation->customer_company }}</div>@endif
            @if ($recipientPhone !== '')<div style="padding-top: 1pt;">{{ $recipientPhone }}</div>@endif
            @if ($recipientEmail !== '')<div style="padding-top: 1pt;">{{ $recipientEmail }}</div>@endif
            @if ($recipientAddress !== '')<div class="muted" style="padding-top: 1pt;">{{ $recipientAddress }}</div>@endif
        </td>
        <td style="padding: 0 28pt 0 0; vertical-align: top;">
            <table width="100%" style="border: 0.8pt solid #e5e7eb; background-color: #fafafa;">
                <tr><td class="muted" style="padding: 5pt 8pt;">Date</td><td style="padding: 5pt 8pt; text-align: right;"><b>{{ \App\Support\LocalTime::date($quotation->created_at) }}</b></td></tr>
                @if ($quotation->valid_until)
                    <tr><td class="muted" style="padding: 5pt 8pt;">Valid until</td><td style="padding: 5pt 8pt; text-align: right;"><b>{{ \App\Support\LocalTime::date($quotation->valid_until) }}</b></td></tr>
                @endif
                @if ($quotation->price_type === 'wholesale' || filled($quotation->customer_source))
                    <tr><td class="muted" style="padding: 5pt 8pt;">Price</td><td style="padding: 5pt 8pt; text-align: right;">{{ $quotation->price_type === 'wholesale' ? 'Wholesale' : 'Retail' }}</td></tr>
                @endif
                @if (filled($quotation->required_by))
                    <tr><td class="muted" style="padding: 5pt 8pt;">Required by</td><td style="padding: 5pt 8pt; text-align: right;">{{ $quotation->required_by }}</td></tr>
                @endif
                @if (filled($quotation->referred_by))
                    <tr><td class="muted" style="padding: 5pt 8pt;">Reference</td><td style="padding: 5pt 8pt; text-align: right;">{{ $quotation->referred_by }}</td></tr>
                @endif
                @if ($quotation->creator)
                    <tr><td class="muted" style="padding: 5pt 8pt;">Prepared by</td><td style="padding: 5pt 8pt; text-align: right;">{{ $quotation->creator->name }}</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

{{-- Lines. --}}
<div style="padding: 16pt 28pt 0 28pt;">
    <table class="items">
        <thead>
            <tr>
                <th style="width: 18pt;">#</th>
                <th>Description</th>
                <th class="num" style="width: 40pt;">Qty</th>
                <th class="num" style="width: 82pt;">Unit price ({{ $symbol }})</th>
                <th class="num" style="width: 90pt;">Amount ({{ $symbol }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quotation->items as $index => $item)
                @php($serials = array_values(array_filter((array) $item->serial_numbers)))
                <tr>
                    <td class="muted">{{ $index + 1 }}</td>
                    <td>
                        <b>{{ $item->product?->name ?? $item->item_name }}</b>@if ($item->variant_label) <span class="muted">({{ $item->variant_label }})</span>@endif
                        @if ($item->product?->sku)<div class="serial">SKU: {{ $item->product->sku }}</div>@endif
                        @if (filled($item->model))<div class="serial">Model: {{ $item->model }}</div>@endif
                        @if ($serials !== [])
                            <div class="serial" style="padding-top: 2pt;">Serial / QR: {{ implode(', ', $serials) }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $item->quantity }}@if (filled($item->unit)) <span class="muted">{{ $item->unit }}</span>@endif</td>
                    <td class="num">{{ $money($item->unit_price) }}</td>
                    <td class="num"><b>{{ $money($item->subtotal) }}</b></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

{{-- Note left, totals right. --}}
<table width="100%" style="margin-top: 12pt;">
    <tr>
        <td style="padding: 0 16pt 0 28pt; vertical-align: top;">
            @if ($noteText !== '' || $terms !== [])
                <div class="label">NOTE &amp; TERMS</div>
                @if ($noteText !== '')<div style="padding-top: 3pt; line-height: 13pt;">{!! nl2br(e($noteText)) !!}</div>@endif
                @foreach ($terms as $term)<div style="padding-top: 3pt;">{{ $term }}</div>@endforeach
            @endif
        </td>
        <td style="padding: 0 28pt 0 0; vertical-align: top; width: 220pt;">
            <table width="100%" style="border-collapse: collapse;">
                <tr><td class="muted" style="padding: 4pt 6pt;">Subtotal</td><td class="num" style="padding: 4pt 6pt;">{{ $symbol }} {{ $money($subtotal) }}</td></tr>
                @if ((float) $quotation->discount_amount > 0)
                    <tr><td class="muted" style="padding: 4pt 6pt;">Discount</td><td class="num" style="padding: 4pt 6pt;">− {{ $symbol }} {{ $money($quotation->discount_amount) }}</td></tr>
                @endif
                <tr>
                    <td style="padding: 8pt 6pt; background-color: {{ $color }}; color: {{ $fg }}; font-weight: bold; font-size: 11pt;">Total</td>
                    <td class="num" style="padding: 8pt 6pt; background-color: {{ $color }}; color: {{ $fg }}; font-weight: bold; font-size: 11pt;">{{ $symbol }} {{ $money($quotation->total_amount) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<table width="100%" style="margin-top: 34pt;">
    <tr>
        <td style="padding: 0 0 0 28pt; vertical-align: bottom;" class="muted">
            Thank you for your interest in {{ $brand['name'] }}.@if ($quotation->valid_until) This quotation is valid until {{ \App\Support\LocalTime::date($quotation->valid_until) }}.@endif
        </td>
        <td style="padding: 0 28pt 0 0; text-align: right; width: 180pt;">
            <div style="border-top: 0.8pt solid #9ca3af; padding-top: 4pt;" class="muted">Authorised signature</div>
        </td>
    </tr>
</table>
</body>
</html>
