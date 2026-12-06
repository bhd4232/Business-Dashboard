@php
    use App\Support\MoneyFormatter;
    $money = fn ($v) => MoneyFormatter::currency((float) $v);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
    $lakh = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $df = $company['date_format'] ?? 'd M Y';
    $isLoss = $figures['net'] < 0;
@endphp
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Profit share report') }} — {{ $headline }}</title>
    @include('investments.reports.partials.report-styles')
</head>
<body>
    <div class="print-actions">
        <button class="print-button" id="report-print" type="button">@include('partials.print-icon')Print</button>
    </div>

    <div class="sheet">
        <div class="head">
            <div class="brand">
                {{ $company['name'] }}
                @if (! empty($company['address']))<div class="sub">{{ $company['address'] }}</div>@endif
            </div>
            @if (! empty($company['logo_url']))
                <img src="{{ $company['logo_url'] }}" alt="{{ $company['name'] }}">
            @endif
        </div>

        <h1 class="title">{{ $headline }}</h1>
        @if (filled($report->machine_name))
            <div class="deal">{{ __('Machine / goods name') }}: <strong>{{ $report->machine_name }}</strong></div>
        @endif

        <table>
            <thead><tr><th>{{ __('Purchase') }}</th><th class="num">{{ __('Amount BDT') }}</th></tr></thead>
            <tbody>
                @foreach ($report->purchase_items ?? [] as $item)
                    <tr><td>{{ $item['label'] }}</td><td class="num">{{ $money($item['amount']) }}</td></tr>
                @endforeach
                <tr class="total"><td>{{ __('Total purchase') }}</td><td class="num">{{ $money($figures['purchase_total']) }}</td></tr>
            </tbody>
        </table>

        <div class="kv"><span class="k">{{ __('Selling amount') }}</span><span class="v">{{ $money($figures['selling']) }}</span></div>
        <div class="kv"><span class="k">{{ __('Gross profit') }} ({{ $pct($figures['gross_percent']) }})</span><span class="v">{{ $money($figures['gross']) }}</span></div>

        @if (! empty($report->local_items))
            <table>
                <thead><tr><th>{{ __('Local BD expenses') }}</th><th class="num">{{ __('Amount BDT') }}</th></tr></thead>
                <tbody>
                    @foreach ($report->local_items as $item)
                        <tr><td>{{ $item['label'] }}</td><td class="num">{{ $money($item['amount']) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>{{ __('Total local BD expenses') }}</td><td class="num">{{ $money($figures['local_total']) }}</td></tr>
                </tbody>
            </table>
        @endif

        @if ($isLoss)
            <div class="kv"><span class="k"><strong>{{ __('Loss') }}</strong></span><span class="v">{{ $money($figures['loss']) }}</span></div>
            <div class="callout">{{ __('This project made a loss. No profit is shared, and nothing is cut from the investors\' capital.') }}</div>
        @else
            <div class="kv"><span class="k">{{ __('Net profit') }} ({{ $pct($figures['net_percent']) }})</span><span class="v">{{ $money($figures['net']) }}</span></div>

            <div class="callout">
                <div class="kv"><span class="k">{{ $pct($figures['investor_percent']) }} {{ __('to investors') }}</span><span class="big">{{ $money($figures['pool']) }}</span></div>
                <div class="kv"><span class="k">{{ __('Investors\' profit on the purchase') }} ({{ $figures['cycle_days'] }} {{ __('days') }})</span><span class="v">{{ $pct($figures['pool_percent']) }}</span></div>
                <div class="kv"><span class="k">{{ __('Yearly') }}</span><span class="v">{{ $pct($figures['yearly_percent']) }}</span></div>
                <div class="kv"><span class="k">{{ __('Profit per lakh') }}</span><span class="big">{{ $money($figures['rate_per_lac']) }}</span></div>
            </div>
        @endif

        <table>
            <thead>
                <tr>
                    <th>{{ $single ? __('Investor') : __('Investors') }}</th>
                    <th class="num">{{ __('Invested (lakh)') }}</th>
                    <th class="num">{{ __('Profit') }}</th>
                    <th>{{ __('Bank account') }}</th>
                    <th>{{ __('Paid on') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td>{{ $line['name'] }}
                            @unless ($single)
                                <a class="no-print" href="{{ \App\Support\ImsPanelLinks::route('investments.reports.profit-share-investor', ['project' => $project->getKey(), 'investor' => $line['investor_id']]) }}">↗</a>
                            @endunless
                        </td>
                        <td class="num">{{ $lakh($line['lakhs']) }} × {{ $money($figures['rate_per_lac']) }}</td>
                        <td class="num">{{ $money($line['profit']) }}</td>
                        <td>{{ $line['bank'] ?: '—' }}</td>
                        <td>{{ $line['paid_on'] ? $line['paid_on']->format($df) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @include('investments.reports.partials.print-script', ['autoPrint' => $autoPrint])
</body>
</html>
