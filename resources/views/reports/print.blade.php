<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @include('investments.reports.partials.report-styles')
    <style>
        @page { size: A4 landscape; }
        .sheet { max-width: none; }
        td.wrap { white-space: normal; }
        .period { color: #4b5563; }
        h2 { break-after: avoid; font-size: 13px; margin: 14px 0 2px; }
        .kpis { display: grid; gap: 8px; grid-template-columns: repeat(4, minmax(0, 1fr)); margin: 8px 0 14px; }
        .kpi { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 10px; break-inside: avoid; }
        .kpi .label { color: #4b5563; font-size: 10px; }
        .kpi .value { font-size: 16px; font-weight: 700; }
        .kpi .note { color: #6b7280; font-size: 10px; }
        .kpi.lead { border: 2px solid #111827; grid-column: span 4; }
        .kpi.lead .value { font-size: 24px; }
        .kpi.lead.success { background: #ecfdf5; border-color: #047857; }
        .kpi.lead.success .value { color: #047857; }
        .kpi.lead.danger { background: #fef2f2; border-color: #b91c1c; }
        .kpi.lead.danger .value { color: #b91c1c; }
        .bar { background: #257de0; border-radius: 2px; display: block; height: 8px; min-width: 2px; }
        td.bar-cell { width: 25%; }
    </style>
</head>
<body>
    <div class="print-actions">
        <button class="print-button" id="report-print" type="button">@include('partials.print-icon'){{ __('Print') }}</button>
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

        <h1 class="title">{{ $title }}</h1>
        <div class="deal period">
            {{ $period ?? __('As of :date', ['date' => \App\Support\LocalTime::now()->format(\App\Support\LocalTime::dateFormat())]) }}@if ($view) · {{ $view }}@endif
        </div>

        @if (count($metrics) > 0)
            <div class="kpis">
                @foreach (collect($metrics)->sortByDesc(fn ($metric) => $metric->lead) as $metric)
                    <div @class(['kpi', 'lead' => $metric->lead, $metric->tone => $metric->lead])>
                        <div class="label">{{ $metric->label }}</div>
                        <div class="value">{{ $metric->formatted() }}</div>
                        @if ($metric->subLine())<div class="note">{{ $metric->subLine() }}</div>@endif
                    </div>
                @endforeach
            </div>
        @endif

        @if (count($summary) > 0)
            <table>
                <thead>
                    <tr><th colspan="2">{{ $summaryTitle }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($summary as $line)
                        <tr @class(['total' => $line['strong']])>
                            <td>
                                {{ $line['label'] }}
                                @if ($line['note'])<div class="period">{{ $line['note'] }}</div>@endif
                            </td>
                            <td class="num">{{ $line['value'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @foreach ($breakdowns as $breakdown)
            @php
                $shown = array_values(array_filter($breakdown->columns, fn ($column) => $column->onScreen));
                $max = $breakdown->barMax();
            @endphp
            <h2>{{ $breakdown->title }}</h2>
            <table>
                <thead>
                    <tr>
                        @foreach ($shown as $column)
                            <th @class(['num' => $column->isNumeric()])>{{ $column->label }}</th>
                            @if ($column->key === $breakdown->bar && $max > 0)<th></th>@endif
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($breakdown->rows as $row)
                        <tr>
                            @foreach ($shown as $column)
                                <td @class(['num' => $column->isNumeric()])>{{ \App\Reports\ReportFormatter::screen($column, $row[$column->key] ?? null) }}</td>
                                @if ($column->key === $breakdown->bar && $max > 0)
                                    <td class="bar-cell"><span class="bar" style="width: {{ round(abs((float) ($row[$column->key] ?? 0)) / $max * 100, 1) }}%"></span></td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        @foreach ($charts as $chart)
            @php
                $max = collect($chart->series[0]['data'] ?? [])->map(fn ($value) => abs($value))->max();
            @endphp
            <h2>{{ $chart->title }}</h2>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Date') }}</th>
                        @foreach ($chart->series as $series)
                            <th class="num">{{ $series['label'] }}</th>
                        @endforeach
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($chart->labels as $index => $label)
                        {{-- A day with nothing to show is left out of the file. --}}
                        @continue(collect($chart->series)->every(fn (array $series): bool => (float) ($series['data'][$index] ?? 0) == 0.0))
                        <tr>
                            <td>{{ $label }}</td>
                            @foreach ($chart->series as $series)
                                <td class="num">{{ \App\Support\MoneyFormatter::number($series['data'][$index] ?? 0) }}</td>
                            @endforeach
                            <td class="bar-cell">@if ($max > 0)<span class="bar" style="width: {{ round(abs($chart->series[0]['data'][$index] ?? 0) / $max * 100, 1) }}%"></span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <h2>{{ __('Full list') }}</h2>
        <table>
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th @class(['num' => $column->isNumeric()])>{{ $column->label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach ($columns as $column)
                            <td @class(['num' => $column->isNumeric(), 'wrap' => $column->wrap])>{{ $row[$column->key] }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $columns->count() }}">{{ __('No data found.') }}</td>
                    </tr>
                @endforelse

                @if (count($rows) > 0 && count($totals) > 0)
                    <tr class="total">
                        @foreach ($columns as $index => $column)
                            <td @class(['num' => $column->isNumeric()])>
                                @if ($index === 0)
                                    {{ __('Total') }}
                                @else
                                    {{ $totals[$column->label] ?? '' }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>

        <div class="foot">
            {{ $company['name'] }} &mdash; {{ __('Generated :time', ['time' => now()->format('d M Y, h:i A')]) }}
        </div>
    </div>

    @include('investments.reports.partials.print-script', ['autoPrint' => $autoPrint])
</body>
</html>
