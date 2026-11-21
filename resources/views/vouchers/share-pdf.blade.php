<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $voucher->voucher_number }}</title>
    <style>
        body { font-family: anekbangla; font-size: 12px; color: #111827; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        .muted { color: #6b7280; }
        .head { margin-bottom: 12px; }
        .amount { font-size: 26px; font-weight: bold; margin: 2px 0 0; }
        .panel { border: 1px solid #d1d5db; padding: 10px 12px; margin-top: 12px; }
        .panel .label { font-size: 10px; color: #6b7280; text-transform: uppercase; }
        .account { font-size: 17px; font-weight: bold; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        td { padding: 6px 0; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        td.value { text-align: right; }
        .note { margin-top: 14px; font-size: 10px; color: #6b7280; }
    </style>
</head>
<body>
    @php
        $money = \App\Support\MoneyFormatter::currency((float) $voucher->amount, $currency);
        $name = is_array($company) ? ($company['name'] ?? '') : (string) ($company->name ?? '');
    @endphp
    <div class="head">
        <h1>{{ __('Payment voucher') }}</h1>
        <div class="muted">{{ $name }}</div>
    </div>

    <div class="muted">{{ $voucher->voucher_number }} · {{ __('Waiting for payment') }}</div>
    <div class="amount">{{ $money }}</div>

    <div class="panel">
        <div class="label">{{ __('Pay to') }}</div>
        @if (filled($to['name']) || filled($to['phone']))
            <div>{{ collect([$to['name'], $to['phone']])->filter()->implode(' · ') }}</div>
        @endif
        @if (filled($to['account']))
            <div class="account">{{ $to['method'] }} · {{ $to['account'] }}</div>
        @elseif (filled($to['method']))
            <div>{{ $to['method'] }}</div>
        @endif
    </div>

    <table>
        @if ($voucher->account)
            <tr><td>{{ __('Paid from') }}</td><td class="value">{{ $voucher->account->name }}</td></tr>
        @endif
        @if ($voucher->expenseCategory)
            <tr><td>{{ __('Expense category') }}</td><td class="value">{{ $voucher->expenseCategory->name }}</td></tr>
        @endif
        @if (filled($voucher->purpose))
            <tr><td>{{ __('Notes') }}</td><td class="value">{{ $voucher->purpose }}</td></tr>
        @endif
        <tr><td>{{ __('Date') }}</td><td class="value">{{ $voucher->created_at?->format('d M Y, h:i A') }}</td></tr>
        @if ($voucher->submitter)
            <tr><td>{{ __('Prepared by') }}</td><td class="value">{{ $voucher->submitter->name }}</td></tr>
        @endif
    </table>

    <p class="note">{{ __('After paying, write the transaction ID on the voucher in the ERP and approve it. This link then stops working.') }}</p>
</body>
</html>
