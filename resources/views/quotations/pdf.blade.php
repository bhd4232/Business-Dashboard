{{-- The quotation as a PDF file (QuotationPdfService), drawn by dompdf in English. Layout of the Noor Solar quotation
     (owner 2026-12-26, docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §1): letterhead, Bill to + Quotation details, the
     lines, sub total / grand total with the amount in words, notes, terms, and the two signature places. --}}
@php
    $company = $quotation->company;
    $money = fn ($amount): string => \App\Support\MoneyFormatter::number((float) $amount);
    $subtotal = (float) $quotation->items->sum('subtotal');
    $recipient = $quotation->recipientName();
    $phone = $quotation->recipientPhone();
    $email = $quotation->customer_email ?: $quotation->customer?->email;
    $address = $quotation->customer_address ?: $quotation->customer?->address;
    $date = fn ($value): string => \Illuminate\Support\Carbon::parse($value)->format('d M Y');
    $terms = array_values(array_filter([
        'All prices are in Bangladeshi Taka (BDT), per unit as listed.',
        $quotation->valid_until ? 'This quotation is valid until '.$quotation->valid_until->format('d M Y').', subject to stock and shipment availability.' : null,
        'Payment: '.($quotation->payment_terms ?: 'as per the commercial terms agreed with our sales desk.'),
        'Delivery: '.($quotation->delivery_terms ?: 'delivery point and schedule confirmed at order.'),
        'Warranty, transport scope, tax/AIT/VAT responsibility and handover follow the covering commercial terms.',
        ($company?->name ?? 'We').' confirms model specifications in writing before dispatch.',
    ]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quotation {{ $quotation->quotation_number }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #17251F; margin: 0; }
        .band { background: #074031; color: #fff; padding: 22px 36px 16px; border-bottom: 4px solid #FEBE16; }
        .band table { width: 100%; border-collapse: collapse; }
        .band td { vertical-align: top; padding: 0; border: none; }
        .brand { font-size: 18px; font-weight: bold; letter-spacing: .5px; }
        .gold { color: #FEBE16; }
        .soft { color: #DDE7E2; font-size: 9px; }
        .doc-title { font-size: 22px; font-weight: bold; text-align: right; }
        .wrap { padding: 18px 36px 0; }
        .boxes { width: 100%; border-collapse: separate; border-spacing: 0; }
        .box { width: 49%; background: #F4F7F5; border: 1px solid #DCE4E0; border-left: 3px solid #074031; padding: 9px 10px; vertical-align: top; }
        .gap { width: 2%; }
        .label { color: #4F6B60; font-size: 8px; font-weight: bold; text-transform: uppercase; margin-bottom: 4px; }
        .name { font-size: 12px; font-weight: bold; margin-bottom: 3px; }
        .facts td { padding: 1px 0; border: none; }
        .facts .k { color: #62706A; width: 42%; }
        .facts .v { font-weight: bold; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 14px; }
        table.items th { background: #074031; color: #fff; font-size: 8.5px; text-transform: uppercase; padding: 6px 5px; text-align: left; }
        table.items td { padding: 6px 5px; border-bottom: 1px solid #E3E9E6; }
        .num { text-align: right; }
        .center { text-align: center; }
        .muted { color: #62706A; }
        .totals { width: 250px; margin-left: auto; margin-top: 10px; border-collapse: collapse; }
        .totals td { padding: 4px 8px; border: none; }
        .grand td { background: #074031; color: #fff; font-weight: bold; }
        .grand .amount { color: #FEBE16; font-size: 11px; }
        .words { margin-top: 6px; font-style: italic; text-align: right; color: #17251F; }
        .section { margin-top: 16px; }
        .section-title { background: #EEF3F0; color: #4F6B60; font-weight: bold; font-size: 9px; padding: 4px 8px; border-left: 3px solid #074031; margin-bottom: 6px; }
        ol { margin: 0; padding-left: 16px; }
        li { margin-bottom: 2px; }
        .sign { width: 100%; margin-top: 40px; border-collapse: collapse; }
        .sign td { width: 50%; border: none; padding: 0 10px 0 0; vertical-align: bottom; }
        .sign .line { border-top: 1px solid #17251F; padding-top: 4px; }
        .footer { position: fixed; bottom: 18px; left: 36px; right: 36px; border-top: 1px solid #DCE4E0; padding-top: 5px; font-size: 7.5px; color: #62706A; }
    </style>
</head>
<body>
    <div class="band">
        <table>
            <tr>
                <td>
                    <div class="brand">{{ \Illuminate\Support\Str::upper((string) $company?->name) }}</div>
                    @if ($company?->address)<div class="soft">{{ $company->address }}</div>@endif
                    <div class="soft">
                        {{ collect([$company?->phone, $company?->email, $company?->domain])->filter()->implode('  |  ') }}
                    </div>
                </td>
                <td style="text-align: right;">
                    <div class="doc-title">QUOTATION</div>
                    <div class="gold"><strong>No. {{ $quotation->quotation_number }}</strong></div>
                    <div class="soft">Date: {{ $date($quotation->created_at ?? now()) }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="wrap">
        <table class="boxes">
            <tr>
                <td class="box">
                    <div class="label">Bill to</div>
                    <div class="name">{{ $recipient ?: '—' }}</div>
                    @if ($quotation->customer_company)<div>{{ $quotation->customer_company }}</div>@endif
                    @if ($phone)<div>Phone: {{ $phone }}</div>@endif
                    @if ($email)<div>Email: {{ $email }}</div>@endif
                    @if ($address)<div>Address: {{ $address }}</div>@endif
                    @if ($quotation->lead?->reference)<div class="muted">Request: {{ $quotation->lead->reference }}</div>@endif
                </td>
                <td class="gap"></td>
                <td class="box">
                    <div class="label">Quotation details</div>
                    <table class="facts">
                        <tr><td class="k">Quotation No.</td><td class="v">{{ $quotation->quotation_number }}</td></tr>
                        <tr><td class="k">Issue Date</td><td class="v">{{ $date($quotation->created_at ?? now()) }}</td></tr>
                        @if ($quotation->valid_until)<tr><td class="k">Valid Until</td><td class="v">{{ $quotation->valid_until->format('d M Y') }}</td></tr>@endif
                        <tr><td class="k">Price</td><td class="v">{{ $quotation->price_type === 'wholesale' ? 'Wholesale' : 'Retail' }}</td></tr>
                        @if ($quotation->creator?->name)<tr><td class="k">Prepared By</td><td class="v">{{ $quotation->creator->name }}</td></tr>@endif
                        @if ($quotation->required_by)<tr><td class="k">Required By</td><td class="v">{{ $quotation->required_by }}</td></tr>@endif
                        @if ($quotation->referred_by)<tr><td class="k">Reference</td><td class="v">{{ $quotation->referred_by }}</td></tr>@endif
                    </table>
                </td>
            </tr>
        </table>

        <table class="items">
            <thead>
                <tr>
                    <th class="center" style="width: 22px;">#</th>
                    <th>Item description</th>
                    <th style="width: 80px;">Model</th>
                    <th class="num" style="width: 40px;">Qty</th>
                    <th class="center" style="width: 44px;">Unit</th>
                    <th class="num" style="width: 75px;">Unit price</th>
                    <th class="num" style="width: 85px;">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($quotation->items as $index => $item)
                    <tr>
                        <td class="center">{{ $index + 1 }}</td>
                        <td>{{ $item->displayName() }}</td>
                        <td class="muted">{{ $item->model ?: ($item->product?->model_number ?: '—') }}</td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td class="center">{{ $item->unit ?: 'pcs' }}</td>
                        <td class="num">{{ $money($item->unit_price) }}</td>
                        <td class="num">{{ $money($item->subtotal) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">Items will be confirmed by our sales team.</td></tr>
                @endforelse
            </tbody>
        </table>

        <table class="totals">
            <tr><td class="muted">Sub Total</td><td class="num"><strong>{{ $money($subtotal) }}</strong></td></tr>
            @if ((float) $quotation->discount_amount > 0)
                <tr><td class="muted">Discount</td><td class="num">- {{ $money($quotation->discount_amount) }}</td></tr>
            @endif
            <tr class="grand"><td>GRAND TOTAL (BDT)</td><td class="num amount">Tk {{ $money($quotation->total_amount) }}</td></tr>
        </table>
        <div class="words">In words: {{ \App\Support\NumberToWords::takaInWords((float) $quotation->total_amount) }}</div>

        @if ($quotation->notes)
            <div class="section">
                <div class="section-title">NOTES</div>
                <div>{!! nl2br(e($quotation->notes)) !!}</div>
            </div>
        @endif

        <div class="section">
            <div class="section-title">TERMS &amp; CONDITIONS</div>
            <ol>
                @foreach ($terms as $term)
                    <li>{{ $term }}</li>
                @endforeach
            </ol>
        </div>

        <table class="sign">
            <tr>
                <td><div class="line"><strong>Customer Acceptance</strong><br><span class="muted">Signature, name &amp; date</span></div></td>
                <td><div class="line"><strong>For {{ $company?->name }}</strong><br><span class="muted">Authorized Signature{{ $quotation->creator?->name ? ' · '.$quotation->creator->name : '' }}</span></div></td>
            </tr>
        </table>
    </div>

    <div class="footer">This is a computer-generated quotation from {{ $company?->name }}.@if ($company?->domain)  |  {{ $company->domain }}@endif</div>
</body>
</html>
