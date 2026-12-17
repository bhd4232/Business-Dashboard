{{-- The quotation as a PDF file (QuotationPdfService), drawn by dompdf in English: the same lines as the public page. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Quotation') }} {{ $quotation->quotation_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { text-align: left; padding: 6px 4px; border-bottom: 1px solid #e5e7eb; }
        th { color: #6b7280; font-size: 10px; text-transform: uppercase; }
        .num { text-align: right; }
        .totals { width: 260px; margin-left: auto; margin-top: 10px; }
        .totals td { border: none; padding: 3px 4px; }
        .grand td { font-weight: bold; border-top: 2px solid #111827; }
    </style>
</head>
<body>
    <h1>{{ $quotation->company?->name }}</h1>
    <p class="muted">
        {{ __('Quotation') }} <strong>{{ $quotation->quotation_number }}</strong> · {{ $quotation->created_at?->format('d M Y') }}
        @if ($quotation->valid_until)
            · {{ __('Valid until') }} {{ $quotation->valid_until->format('d M Y') }}
        @endif
    </p>
    @php($recipient = $quotation->customer?->name ?? $quotation->lead?->name)
    @if ($recipient)
        <p>{{ __('Prepared for') }}: <strong>{{ $recipient }}</strong>@if ($quotation->lead?->reference) ({{ $quotation->lead->reference }})@endif</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>{{ __('Item') }}</th>
                <th class="num">{{ __('Qty') }}</th>
                <th class="num">{{ __('Unit Price') }}</th>
                <th class="num">{{ __('Subtotal') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quotation->items as $item)
                <tr>
                    <td>{{ $item->product?->name }}@if ($item->variant_label) ({{ $item->variant_label }})@endif</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">Tk {{ \App\Support\MoneyFormatter::number((float) $item->unit_price) }}</td>
                    <td class="num">Tk {{ \App\Support\MoneyFormatter::number((float) $item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('Subtotal') }}</td><td class="num">Tk {{ \App\Support\MoneyFormatter::number((float) $quotation->items->sum('subtotal')) }}</td></tr>
        @if ((float) $quotation->discount_amount > 0)
            <tr><td>{{ __('Discount') }}</td><td class="num">-Tk {{ \App\Support\MoneyFormatter::number((float) $quotation->discount_amount) }}</td></tr>
        @endif
        <tr class="grand"><td>{{ __('Total') }}</td><td class="num">Tk {{ \App\Support\MoneyFormatter::number((float) $quotation->total_amount) }}</td></tr>
    </table>
</body>
</html>
