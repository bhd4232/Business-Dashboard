@php
    use App\Support\Code128;

    // One sticker for every carton after the first: carton 1 carries the slip cut from the invoice. No amount is
    // printed, so nobody collects the money a second time at another carton.
    $booking = $order->latestCourierBooking;
    $lots = $booking?->lotCount() ?? 1;
    $resellerBrand = $order->showsResellerBranding();
    $brandName = $resellerBrand ? ($order->reseller?->resellerStoreName() ?? '') : ($company['name'] ?? '');
    $hotline = $resellerBrand ? null : ($invoice['hotline'] ?? null);
    $parcelId = $booking?->provider_reference ?: $booking?->tracking_id;
    $barcode = Code128::svg($order->parcelBarcodeValue());
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lot stickers {{ $order->order_number }}</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 12px; font-family: Arial, 'Noto Sans Bengali', sans-serif; color: #000; background: #fff; }
        .toolbar { max-width: 190mm; margin: 0 auto 12px; text-align: right; }
        .toolbar button { padding: 8px 18px; font-size: 14px; cursor: pointer; }
        .sticker { max-width: 190mm; margin: 0 auto 6mm; padding: 5mm; border: 2px dashed #000; break-inside: avoid; }
        .head { display: flex; justify-content: space-between; align-items: center; gap: 12px; border-bottom: 2px solid #000; padding-bottom: 3mm; }
        .brand { font-size: 18px; font-weight: 700; }
        .lot { font-size: 44px; font-weight: 800; line-height: 1; white-space: nowrap; }
        .lot small { display: block; font-size: 12px; font-weight: 700; text-align: right; }
        .body { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6mm; padding-top: 3mm; }
        .to { flex: 1 1 60mm; font-size: 14px; line-height: 1.45; }
        .ref { flex: 1 1 70mm; text-align: right; font-size: 14px; line-height: 1.45; }
        .ref svg { max-width: 100%; height: 14mm; }
        .parcel { font-size: 26px; font-weight: 800; }
        @media print { body { padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" id="print">Print</button></div>

    @forelse ($lots > 1 ? range(2, $lots) : [] as $lot)
        <section class="sticker">
            <div class="head">
                <div>
                    <div class="brand">{{ $brandName }}</div>
                    @if (filled($hotline))
                        <div>Hotline: {{ $hotline }}</div>
                    @endif
                </div>
                <div class="lot"><small>LOT</small>{{ $lot }}/{{ $lots }}</div>
            </div>
            <div class="body">
                <div class="to">
                    <strong>{{ $booking->recipient_name ?: $order->customer?->name ?: $order->customer_name }}</strong><br>
                    {{ $booking->recipient_phone ?: $order->customer?->phone }}<br>
                    {{ $booking->recipient_address ?: $order->customer?->address }}
                </div>
                <div class="ref">
                    <div>{{ $booking->provider?->name }}</div>
                    @if (filled($parcelId))
                        <div class="parcel">{{ $parcelId }}</div>
                    @endif
                    <div>{!! $barcode !!}</div>
                    <div>Invoice No: <strong>{{ $order->order_number }}</strong></div>
                </div>
            </div>
        </section>
    @empty
        <p style="text-align: center">{{ __('This parcel is one lot, so it needs no extra sticker.') }}</p>
    @endforelse

    <script>
        (function () {
            // The Android app's WebView has no window.print() of its own (PrintBridge.java).
            const print = function () {
                if (window.ZzPrintBridge && typeof window.ZzPrintBridge.print === 'function') {
                    window.ZzPrintBridge.print();
                } else {
                    window.print();
                }
            };
            document.getElementById('print').addEventListener('click', print);
            if (new URLSearchParams(window.location.search).get('print') === '1') {
                window.addEventListener('load', function () { setTimeout(print, 50); });
            }
        })();
    </script>
</body>
</html>
