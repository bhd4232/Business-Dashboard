<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $voucher->voucher_number }}</title>
    <style>
        body { font-family: anekbangla; font-size: 12px; color: #111827; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        td { padding: 7px 0; border-bottom: 1px solid #e5e7eb; }
        td.amount { text-align: right; }
        tr.total td { font-weight: bold; border-top: 2px solid #111827; border-bottom: 0; }
        .head { margin-bottom: 10px; }
    </style>
</head>
<body>
    @php
        $money = fn ($value): string => \App\Support\MoneyFormatter::currency((float) $value, $currency);
        $name = is_array($company) ? ($company['name'] ?? '') : (string) ($company->name ?? '');
    @endphp
    <div class="head">
        <h1>{{ __('Payment voucher') }}</h1>
        <div class="muted">{{ $name }}</div>
    </div>
    <table>
        <tr><td>{{ __('Voucher') }}</td><td class="amount">{{ $voucher->voucher_number }}</td></tr>
        <tr><td>{{ __('Date') }}</td><td class="amount">{{ $voucher->created_at?->format('d M Y, h:i A') }}</td></tr>
        <tr><td>{{ __('Reseller') }}</td><td class="amount">{{ $reseller->resellerStoreName() }}</td></tr>
        <tr><td>{{ __('Order') }}</td><td class="amount">{{ $voucher->order?->order_number }}</td></tr>
    </table>
    <table>
        <tr><td>{{ __('Products') }}</td><td class="amount">{{ $money($voucher->product_amount) }}</td></tr>
        <tr><td>{{ __('Delivery charge') }}</td><td class="amount">{{ $money($voucher->delivery_charge) }}</td></tr>
        <tr class="total"><td>{{ __('Total taken from your balance') }}</td><td class="amount">{{ $money($voucher->totalAmount()) }}</td></tr>
        <tr><td class="muted">{{ __('From deposit') }}</td><td class="amount muted">{{ $money($voucher->from_deposit) }}</td></tr>
        <tr><td class="muted">{{ __('From earnings') }}</td><td class="amount muted">{{ $money($voucher->from_earnings) }}</td></tr>
    </table>
    <p class="muted" style="margin-top:16px">{{ $voucher->is_cod
        ? __('The store cost of this cash-on-delivery order was taken from your balance. It is given back when the order is delivered, cancelled or returned.')
        : __('This order was paid from your balance by the store.') }}</p>
</body>
</html>
