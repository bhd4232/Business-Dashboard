{{-- The report as a PDF for management, drawn by mPDF (App\Support\BanglaPdf): no flex or grid, tables only. --}}
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { color: #111827; font-size: 9pt; }
        h1 { font-size: 16pt; margin: 0; }
        h2 { font-size: 11pt; margin: 12px 0 4px; }
        .muted { color: #6b7280; }
        .head { border-bottom: 2px solid #f59e0b; padding-bottom: 8px; margin-bottom: 10px; }
        table { border-collapse: collapse; width: 100%; }
        table.data th { background: #111827; color: #ffffff; font-size: 8pt; text-align: left; padding: 4px 5px; }
        table.data td { border-bottom: 1px solid #e5e7eb; padding: 4px 5px; }
        table.data td.num, table.data th.num { text-align: right; }
        table.data tr.total td { background: #f3f4f6; font-weight: bold; }
        table.detail { font-size: 7.5pt; margin-top: 12px; }
        table.detail td.list-title { border-bottom: 1px solid #111827; font-size: 11pt; font-weight: bold; padding: 0 0 4px; }
        td.kpi { border: 1px solid #e5e7eb; padding: 6px 8px; vertical-align: top; width: 25%; }
        .kpi-label { color: #4b5563; font-size: 8pt; }
        .kpi-value { font-size: 13pt; font-weight: bold; }
        .kpi-note { color: #6b7280; font-size: 7.5pt; }
        td.lead { border: 2px solid #111827; padding: 8px 12px; }
        td.lead.success { border-color: #047857; background: #ecfdf5; }
        td.lead.danger { border-color: #b91c1c; background: #fef2f2; }
        td.lead .kpi-value { font-size: 20pt; }
        td.lead.success .kpi-value { color: #047857; }
        td.lead.danger .kpi-value { color: #b91c1c; }
    </style>
</head>
<body>
    <htmlpagefooter name="report-footer">
        <table width="100%">
            <tr>
                <td class="muted" style="font-size: 7.5pt;">{{ $company['name'] }} &mdash; {{ __('Generated :time', ['time' => \App\Support\LocalTime::now()->format('d M Y, h:i A')]) }}</td>
                <td class="muted" style="font-size: 7.5pt; text-align: right;">{PAGENO} / {nbpg}</td>
            </tr>
        </table>
    </htmlpagefooter>
    <sethtmlpagefooter name="report-footer" value="on" />

    <div class="head">
        <table>
            <tr>
                <td>
                    <div class="muted">{{ $company['name'] }}</div>
                    <h1>{{ $title }}</h1>
                    @if ($period)
                        <div>{{ $period }}@if ($view) · {{ $view }}@endif</div>
                    @elseif ($view)
                        <div>{{ $view }}</div>
                    @else
                        <div>{{ __('As of :date', ['date' => \App\Support\LocalTime::now()->format(\App\Support\LocalTime::dateFormat())]) }}</div>
                    @endif
                </td>
                @if (! empty($company['logo_path']))
                    <td style="text-align: right;"><img src="{{ $company['logo_path'] }}" style="height: 14mm;"></td>
                @endif
            </tr>
        </table>
    </div>

    @php
        $lead = collect($metrics)->first(fn ($metric) => $metric->lead);
        $cards = collect($metrics)->reject(fn ($metric) => $metric->lead)->values();
    @endphp
    @if ($lead)
        <table style="margin-bottom: 6px;">
            <tr>
                <td class="lead {{ $lead->tone }}">
                    <div class="kpi-label">{{ $lead->label }}</div>
                    <div class="kpi-value">{{ $lead->formatted() }}</div>
                    @if ($lead->subLine())<div class="kpi-note">{{ $lead->subLine() }}</div>@endif
                </td>
            </tr>
        </table>
    @endif

    @if ($cards->isNotEmpty())
        <table>
            @foreach ($cards->chunk(4) as $chunk)
                <tr>
                    @foreach ($chunk as $metric)
                        <td class="kpi">
                            <div class="kpi-label">{{ $metric->label }}</div>
                            <div class="kpi-value">{{ $metric->formatted() }}</div>
                            @if ($metric->subLine())<div class="kpi-note">{{ $metric->subLine() }}</div>@endif
                        </td>
                    @endforeach
                    @for ($i = $chunk->count(); $i < 4; $i++)
                        <td></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endif

    @if (count($summary) > 0)
        <h2 keep-with-table="1">{{ $summary_title }}</h2>
        <table class="data">
            @foreach ($summary as $line)
                <tr @class(['total' => $line['strong']])>
                    <td>{{ $line['label'] }}@if ($line['note'])<br><span class="muted">{{ $line['note'] }}</span>@endif</td>
                    <td class="num">{{ $line['value'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @foreach ($breakdowns as $breakdown)
        @php
            $shown = array_values(array_filter($breakdown->columns, fn ($column) => $column->onScreen));
            $max = $breakdown->barMax();
        @endphp
        <h2 keep-with-table="1">{{ $breakdown->title }}</h2>
        <table class="data">
            <thead>
                <tr>
                    @foreach ($shown as $column)
                        <th @class(['num' => $column->isNumeric()])>{{ $column->label }}</th>
                        @if ($column->key === $breakdown->bar && $max > 0)<th style="width: 45mm;"></th>@endif
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($breakdown->rows as $row)
                    <tr>
                        @foreach ($shown as $column)
                            <td @class(['num' => $column->isNumeric()])>{{ \App\Reports\ReportFormatter::screen($column, $row[$column->key] ?? null) }}</td>
                            @if ($column->key === $breakdown->bar && $max > 0)
                                <td><img src="{{ $barImage }}" style="width: {{ max(0.3, round(abs((float) ($row[$column->key] ?? 0)) / $max * 42, 1)) }}mm; height: 2.6mm;"></td>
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
        <h2 keep-with-table="1">{{ $chart->title }}</h2>
        <table class="data">
            <thead>
                <tr>
                    <th>{{ __('Date') }}</th>
                    @foreach ($chart->series as $series)
                        <th class="num">{{ $series['label'] }}</th>
                    @endforeach
                    <th style="width: 45mm;"></th>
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
                        <td>
                            @if ($max > 0)
                                <img src="{{ $barImage }}" style="width: {{ max(0.3, round(abs($chart->series[0]['data'][$index] ?? 0) / $max * 42, 1)) }}mm; height: 2.6mm;">
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    {{-- The list's title is its first header row: it never stays alone at a page's foot, and repeats on every page. --}}
    <table class="data detail">
        <thead>
            <tr>
                <td class="list-title" colspan="{{ $columns->count() }}">{{ __('Full list') }}@if ($truncated) <span class="muted">({{ __('first :shown of :total rows; the Excel file has all of them', ['shown' => count($rows), 'total' => $row_count]) }})</span>@endif</td>
            </tr>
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
                        <td @class(['num' => $column->isNumeric()])>{{ $row[$column->key] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ $columns->count() }}">{{ __('No data found.') }}</td></tr>
            @endforelse

            @if (count($rows) > 0 && count($totals) > 0)
                <tr class="total">
                    @foreach ($columns as $index => $column)
                        <td @class(['num' => $column->isNumeric()])>{{ $index === 0 ? __('Total') : ($totals[$column->label] ?? '') }}</td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>
</body>
</html>
