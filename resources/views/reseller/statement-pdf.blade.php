<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Balance statement') }}</title>
    <style>
        body { font-family: anekbangla; font-size: 10px; color: #111827; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th { text-align: left; border-bottom: 2px solid #111827; padding: 5px 4px; }
        td { padding: 5px 4px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .amount { text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    @php
        $money = fn (float $value): string => \App\Support\MoneyFormatter::currency($value, $currency);
        $day = fn (?string $date): ?string => filled($date) ? \App\Support\LocalTime::date(\Illuminate\Support\Carbon::parse(substr($date, 0, 10), \App\Support\LocalTime::zone())) : null;
    @endphp
    <h1>{{ __('Balance statement') }}</h1>
    <div class="muted">{{ $company?->name }}</div>
    <div>{{ $reseller->resellerStoreName() }} · {{ $reseller->phone }}</div>
    @if (filled($from) || filled($until))
        <div class="muted">{{ __('From') }}: {{ $day($from) ?? '—' }} · {{ __('Until') }}: {{ $day($until) ?? '—' }}</div>
    @endif
    <div class="muted">{{ __('Balance') }}: {{ $money($statement['balance']) }} · {{ __('Deposit') }}: {{ $money($statement['deposit']) }} · {{ __('Withdrawable earnings') }}: {{ $money($statement['earnings']) }}</div>

    <table>
        <thead>
            <tr>
                <th>{{ __('Date') }}</th>
                <th>{{ __('Description') }}</th>
                <th class="amount">{{ __('Amount') }}</th>
                <th class="amount">{{ __('Balance') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['date'] ? \App\Support\LocalTime::dateTime($row['date']) : '' }}</td>
                    <td>{{ $row['description'] }}<br><span class="muted">{{ $row['part'] === \App\Services\ResellerBalanceStatementService::PART_DEPOSIT ? __('Deposit') : __('Earnings') }}@if (filled($row['order'])) · {{ __('Order') }} {{ $row['order'] }}@endif</span></td>
                    <td class="amount">{{ $money($row['amount']) }}</td>
                    <td class="amount">{{ $money($row['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">{{ __('No balance movements yet') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
