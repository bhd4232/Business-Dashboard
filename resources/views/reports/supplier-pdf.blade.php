<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Supplier Report') }}</title>
    <style>
        @page { margin: 26px 28px 28px 28px; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #1c1917; font-family: "DejaVu Sans", sans-serif; font-size: 8.2px; line-height: 1.45; }
        table { border-collapse: collapse; width: 100%; }
        td { vertical-align: top; }
        .r { text-align: right; white-space: nowrap; }
        .mono { font-family: "DejaVu Sans Mono", monospace; }
        .muted { color: #6b665e; }
        .small { font-size: 6.8px; }
        .page { page-break-before: always; }
        .nowrap { white-space: nowrap; }

        .topbar td { vertical-align: middle; padding-bottom: 8px; }
        .topbar-logo { width: 1%; padding-right: 7px; }
        .topbar-logo img { display: block; max-height: 26px; max-width: 110px; }
        .brand { font-size: 10px; font-weight: bold; letter-spacing: -0.01em; }
        .topbar .meta { text-align: right; color: #6b665e; font-size: 6.8px; line-height: 1.45; }

        .band { background: #191612; color: #f6f1e7; border-radius: 10px; padding: 13px 15px 13px 15px; }
        .band table td { vertical-align: bottom; }
        .eyebrow { display: block; color: #b3a998; font-size: 6.2px; font-weight: bold; letter-spacing: 0.14em; text-transform: uppercase; }
        .band-title { margin: 4px 0 2px; font-size: 20px; font-weight: bold; letter-spacing: -0.02em; line-height: 1.15; color: #f6f1e7; }
        .band-chip { display: inline-block; margin-left: 5px; border: 1px solid #4a4238; border-radius: 999px; padding: 1px 6px 1px 6px; color: #cfc4b2; font-size: 6.2px; font-weight: bold; letter-spacing: 0.01em; vertical-align: middle; }
        .band-sub { margin: 0; color: #a89e8d; font-size: 7px; }
        .band-side { text-align: right; width: 34%; vertical-align: bottom; }
        .band-side .eyebrow { color: #b3a998; text-align: right; }
        .band-fig { margin-top: 2px; font-size: 18px; font-weight: bold; letter-spacing: -0.02em; color: #f6f1e7; white-space: nowrap; }

        .facts { margin-top: 8px; border: 1px solid #e7e2d8; border-radius: 8px; background: #fffdf9; }
        .facts td { width: 16.66%; padding: 7px 8px 7px 8px; border-right: 1px solid #efebe2; background: #fffdf9; }
        .facts td:last-child { border-right: 0; }
        .flabel { display: block; color: #6b665e; font-size: 5.8px; font-weight: bold; letter-spacing: 0.07em; text-transform: uppercase; line-height: 1.3; }
        .fvalue { display: block; margin-top: 1px; color: #1c1917; font-size: 10px; font-weight: bold; letter-spacing: -0.01em; line-height: 1.25; }
        .fsub { display: block; margin-top: 1px; color: #6b665e; font-size: 5.8px; line-height: 1.3; }
        .warn { color: #a34d1a; }

        .sec-head { margin: 11px 0 4px 0; page-break-after: avoid; page-break-inside: avoid; }
        .sec-head td { font-size: 6.4px; font-weight: bold; letter-spacing: 0.12em; text-transform: uppercase; color: #6b665e; }
        .sec-head .meta { text-align: right; font-weight: normal; letter-spacing: 0.02em; text-transform: none; font-size: 6.6px; }

        .cols > tbody > tr > td { vertical-align: top; border: 0; padding: 0; }
        .col-left { width: 40%; }
        .col-even { width: 50%; }
        .col-gap { width: 8px; }

        .card { border: 1px solid #e7e2d8; border-radius: 8px; background: #fffdf9; padding: 8px 10px 9px 10px; }
        .card h3 { margin: 0 0 4px 0; color: #6b665e; font-size: 6.1px; font-weight: bold; letter-spacing: 0.1em; text-transform: uppercase; }
        .card h3.spaced { margin-top: 7px; }
        .card-note { margin: 5px 0 0 0; color: #6b665e; font-size: 6.4px; line-height: 1.4; }

        .rows td { padding: 2.8px 0 2.8px 0; border-bottom: 1px solid #efebe2; font-size: 7.8px; vertical-align: bottom; }
        .rows tr:last-child td { border-bottom: 0; }
        .rows td.r { font-weight: bold; padding-left: 8px; }
        .rows td.r.wrap { white-space: normal; word-wrap: break-word; font-weight: normal; }
        .rows td.neg { color: #a34d1a; }
        .rows tr.total td { border-bottom: 0; border-top: 1px solid #1c1917; font-weight: bold; padding-top: 3.4px; }
        .rows tr.final td { border-bottom: 0; border-top: 1.5px solid #1c1917; font-weight: bold; padding-top: 3.8px; }
        .rows tr.muted-row td { color: #6b665e; }
        .rows tr.muted-row td.r { color: #6b665e; }

        .rail td { padding: 5px 2px 5px 2px; border-bottom: 1px solid #efebe2; vertical-align: middle; }
        .rail tr:last-child td { border-bottom: 0; }
        .rail-tile { width: 30px; }
        .tile { display: inline-block; width: 22px; height: 22px; line-height: 22px; text-align: center; border: 1px solid #dec9a4; border-radius: 5px; background: #f2e8d6; color: #8a5a1f; font-size: 6.4px; font-weight: bold; letter-spacing: 0.02em; vertical-align: middle; }
        .tile-lg { width: 32px; height: 32px; line-height: 32px; border-radius: 7px; font-size: 8.4px; }
        .rail-name { font-size: 8.4px; font-weight: bold; color: #1c1917; }
        .rail-sub { display: block; color: #6b665e; font-size: 6.5px; margin-top: 1px; }
        .rail-meta { color: #6b665e; font-size: 6.8px; text-align: right; white-space: nowrap; }
        .rail-net { text-align: right; white-space: nowrap; padding-left: 10px; }
        .rail-net small { display: block; color: #6b665e; font-size: 5.6px; font-weight: bold; letter-spacing: 0.07em; text-transform: uppercase; }
        .rail-net b { display: block; font-size: 8.4px; font-weight: bold; }
        .rail-total { margin-top: 6px; padding-top: 6px; border-top: 1px solid #efebe2; color: #6b665e; font-size: 6.5px; }
        .rail-total b { color: #1c1917; font-weight: bold; }

        .purchase { margin-bottom: 7px; border: 1px solid #e7e2d8; border-radius: 8px; background: #fffdf9; padding: 8px 10px 8px 10px; page-break-inside: avoid; }
        .purchase:last-child { margin-bottom: 0; }
        .purchase-head td { vertical-align: top; }
        .purchase-date { font-size: 9px; font-weight: bold; color: #1c1917; }
        .purchase-no { margin-left: 5px; color: #6b665e; font-family: "DejaVu Sans Mono", monospace; font-size: 6.8px; }
        .purchase-wh { margin-top: 1px; color: #6b665e; font-size: 6.6px; }
        .purchase-net { text-align: right; width: 26%; }
        .purchase-net small { display: block; color: #6b665e; font-size: 5.6px; font-weight: bold; letter-spacing: 0.08em; text-transform: uppercase; }
        .purchase-net b { display: block; margin-top: 1px; font-size: 11px; font-weight: bold; color: #1c1917; white-space: nowrap; }
        .purchase-products { margin: 5px 0 5px 0; color: #6b665e; font-size: 6.6px; }

        .fgrid { margin-top: 4px; border: 1px solid #efebe2; }
        .fgrid td { width: 25%; padding: 4px 6px 4px 6px; border: 1px solid #efebe2; background: #fffdf9; vertical-align: top; }
        .fgrid.cols-5 td { width: 20%; }
        .fgrid small { display: block; color: #6b665e; font-size: 5.5px; font-weight: bold; letter-spacing: 0.06em; text-transform: uppercase; line-height: 1.25; }
        .fgrid b { display: block; margin-top: 1px; color: #1c1917; font-size: 8px; font-weight: bold; line-height: 1.3; }
        .fgrid .fgrid-pair { border-top: 0; }

        .metaline { margin-top: 4px; color: #6b665e; font-size: 6.6px; }
        .metaline b { color: #1c1917; font-weight: bold; margin-left: 2px; }
        .metaline .dot { color: #c9c2b6; margin: 0 4px 0 4px; }

        .lines { margin-top: 5px; }
        .lines th { padding: 2px 4px 2px 4px; color: #6b665e; font-size: 5.5px; font-weight: bold; letter-spacing: 0.06em; text-transform: uppercase; text-align: left; border-bottom: 1px solid #e7e2d8; }
        .lines th.r { text-align: right; }
        .lines td { padding: 3px 4px 3px 4px; border-bottom: 1px solid #efebe2; font-size: 7.2px; }
        .lines tr:last-child td { border-bottom: 0; }
        .lines td:first-child, .lines th:first-child { padding-left: 0; }
        .lines td:last-child, .lines th:last-child { padding-right: 0; }
        .lines .line-name { font-weight: bold; }
        .lines .line-sku { display: block; color: #6b665e; font-size: 5.8px; font-weight: normal; }

        .footer { margin-top: 8px; padding-top: 5px; border-top: 1px solid #e7e2d8; color: #6b665e; font-size: 6.3px; text-align: right; }

        .prod-top { margin-bottom: 5px; }
        .prod-top td { font-size: 6.6px; color: #6b665e; }
        .prod-top td.r { text-align: right; }
        .prod-head { border: 1px solid #e7e2d8; border-radius: 9px; background: #f7f4ed; padding: 10px 12px 10px 12px; margin-bottom: 7px; }
        .prod-head td { vertical-align: middle; }
        .prod-head-tile { width: 42px; }
        .prod-eyebrow { display: block; color: #6b665e; font-size: 6px; font-weight: bold; letter-spacing: 0.12em; text-transform: uppercase; }
        .prod-title { margin: 2px 0 1px 0; font-size: 16px; font-weight: bold; letter-spacing: -0.02em; line-height: 1.2; color: #1c1917; }
        .prod-meta { color: #6b665e; font-size: 6.8px; }
        .chip { display: inline-block; border: 1px solid #d8c7a4; border-radius: 999px; background: #faf2e1; color: #8a5a1f; padding: 2px 8px 2px 8px; font-size: 6.4px; font-weight: bold; white-space: nowrap; }

        .flow-head td { color: #6b665e; font-size: 6.6px; }
        .flow-head td.r { text-align: right; }
        .flow-head b { color: #1c1917; font-size: 8px; font-weight: bold; }
        .flow-bar { margin-top: 4px; height: 6px; border-collapse: collapse; table-layout: fixed; }
        .flow-bar td { height: 5px; padding: 0; font-size: 0; line-height: 0; }
        .legend { margin-top: 5px; }
        .legend td { padding: 0 4px 0 0; color: #6b665e; font-size: 6.3px; white-space: nowrap; }
        .legend .sq { font-size: 5.4px; }
        .legend b { color: #1c1917; font-weight: bold; margin-left: 2px; }
        .check { margin-top: 5px; color: #6b665e; font-size: 6.2px; }
        .check b { font-weight: bold; }
        .ok { color: #15803d; }
        .bad { color: #b91c1c; }
        .sources { margin-top: 2px; color: #6b665e; font-size: 6.2px; }

        .batch { margin-bottom: 4px; border: 1px solid #efebe2; border-radius: 6px; page-break-inside: avoid; }
        .batch:last-child { margin-bottom: 0; }
        .batch-head { padding: 4px 6px 4px 6px; background: #fbf9f4; }
        .batch-head .purchase-date { font-size: 7.8px; }
        .batch-head .purchase-no { font-size: 6.4px; }
        .batch .fgrid { margin-top: 0; border-left: 0; border-right: 0; }
        .batch .fgrid tr:last-child td { border-bottom: 0; }
        .total-strip { margin-top: 6px; border: 1px solid #efebe2; background: #efebe2; }
        .total-strip td { padding: 4px 4px 4px 4px; border-right: 1px solid #efebe2; background: #fffdf9; vertical-align: top; }
        .total-strip td:last-child { border-right: 0; }
        .total-strip .total-name { width: 6%; color: #6b665e; font-size: 5.8px; font-weight: bold; letter-spacing: 0.06em; text-transform: uppercase; }
        .total-strip small { display: block; color: #6b665e; font-size: 5.2px; font-weight: bold; letter-spacing: 0.04em; text-transform: uppercase; line-height: 1.2; }
        .total-strip b { display: block; margin-top: 1px; font-size: 7.2px; font-weight: bold; color: #1c1917; }
    </style>
</head>
<body>
    @php
        $currency = $company['currency'] ?? 'BDT';
        $n = fn ($amount) => \App\Support\MoneyFormatter::number($amount);
        $m = $n;
        $dateFormat = $company['date_format'] ?? 'd M Y';
        $s = $report['summary'];
        $supplier = $report['supplier'];
        $period = $report['period'];
        $periodText = ($period['from'] ? $period['from']->format($dateFormat) : __('beginning'))
            .' - '.($period['to'] ? $period['to']->format($dateFormat) : __('today'));
        $initials = function (?string $name): string {
            $words = array_values(array_filter(
                preg_split('/\s+/u', trim((string) $name)) ?: [],
                fn (string $word): bool => $word !== '',
            ));

            if ($words === []) {
                return '-';
            }

            if (count($words) === 1) {
                return mb_strtoupper(mb_substr($words[0], 0, 2));
            }

            return mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1));
        };
        $purchaseCount = $s['purchase_count'];
        $purchaseCountText = $n($purchaseCount).' '.($purchaseCount === 1 ? __('purchase') : __('purchases'));
        $productCountText = $n($s['product_count']).' '.($s['product_count'] === 1 ? __('Product') : __('Products'));
        $contact = collect([
            $supplier['company_name'] ?: null,
            $supplier['phone'] ?: null,
        ])->filter()->implode(' · ');
        $batchesByPurchase = collect($report['batches'])->groupBy('purchase_id');
    @endphp

    {{-- Cover: supplier desk, facts, profit working, product index and purchases --}}
    <table class="topbar">
        <tr>
            @if (! empty($company['logo_path']))
                <td class="topbar-logo">
                    <img src="{{ $company['logo_path'] }}" alt="{{ $company['name'] }}">
                </td>
            @endif
            <td>
                <span class="brand">{{ $company['name'] }}</span>
            </td>
            <td class="meta">
                {{ __('Generated') }} {{ $report['generated_at']->format($dateFormat.', h:i A') }}<br>
                {{ __('Amounts in :currency', ['currency' => $currency]) }}
            </td>
        </tr>
    </table>

    <div class="band">
        <table>
            <tr>
                <td>
                    <span class="eyebrow">
                        {{ __('Supplier report') }} · {{ $periodText }}@if ($report['product']) · {{ __('Product') }}: {{ $report['product']['name'] }}@else · {{ __('All products') }}@endif
                    </span>
                    <div class="band-title">
                        {{ $supplier['name'] }}<span class="band-chip">{{ $purchaseCountText }}</span>
                    </div>
                    <p class="band-sub">
                        {{ $contact !== '' ? $contact : '-' }}@if ($supplier['email']) · {{ $supplier['email'] }}@endif
                    </p>
                </td>
                <td class="band-side">
                    <span class="eyebrow">{{ __('Net profit') }}</span>
                    <div class="band-fig">{{ $m($s['net_profit']) }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="facts">
        <tr>
            <td>
                <span class="flabel">{{ __('Sales') }}</span>
                <span class="fvalue">{{ $m($s['revenue']) }}</span>
                <span class="fsub">{{ __(':sold units sold', ['sold' => $n($s['sold'])]) }}</span>
            </td>
            <td>
                <span class="flabel">{{ __('Total landed cost') }}</span>
                <span class="fvalue">{{ $m($s['landed_cost']) }}</span>
                <span class="fsub">{{ __('Purchase :purchase + import :import', ['purchase' => $m($s['purchase_value']), 'import' => $m($s['import_cost'])]) }}</span>
            </td>
            <td>
                <span class="flabel">{{ __('Average sale price') }}</span>
                <span class="fvalue">{{ $s['avg_price'] === null ? '-' : $m($s['avg_price']) }}</span>
                <span class="fsub">{{ __('per unit') }}</span>
            </td>
            <td>
                <span class="flabel">{{ __('Short received') }}</span>
                <span class="fvalue warn">{{ $n($s['short']) }}</span>
                <span class="fsub">{{ __('billed, never delivered') }}</span>
            </td>
            <td>
                <span class="flabel">{{ __('Damaged') }}</span>
                <span class="fvalue warn">{{ $n($s['damaged']) }}</span>
                <span class="fsub">{{ __('delivered, not sellable') }}</span>
            </td>
            <td>
                <span class="flabel">{{ __('Payable to supplier') }}</span>
                <span class="fvalue">{{ $m($supplier['payable']) }}</span>
                <span class="fsub">&nbsp;</span>
            </td>
        </tr>
    </table>

    <table class="cols" style="margin-top: 8px;">
        <tr>
            <td class="col-left">
                <div class="card">
                    <h3>{{ __('Supplier details') }}</h3>
                    <table class="rows">
                        <tr><td style="width: 26%;">{{ __('Company') }}</td><td class="r wrap">{{ $supplier['company_name'] ?: '-' }}</td></tr>
                        <tr><td>{{ __('Phone') }}</td><td class="r wrap">{{ $supplier['phone'] ?: '-' }}</td></tr>
                        <tr><td>{{ __('Email') }}</td><td class="r wrap">{{ $supplier['email'] ?: '-' }}</td></tr>
                        <tr><td>{{ __('Address') }}</td><td class="r wrap">{{ $supplier['address'] ?: '-' }}</td></tr>
                    </table>
                </div>
            </td>
            <td class="col-gap"></td>
            <td>
                @if ($purchaseCount === 0)
                    <div class="card">
                        <h3>{{ __('Summary') }}</h3>
                        <p class="card-note">{{ __('No received purchases from this supplier match these filters.') }}</p>
                    </div>
                @else
                    <div class="card">
                        <h3>{{ __('How the profit is worked out') }}</h3>
                        <table class="rows">
                            <tr><td>{{ __('Sales') }}</td><td class="r">{{ $m($s['revenue']) }}</td></tr>
                            <tr><td>- {{ __('Landed cost of units sold') }}</td><td class="r neg">{{ $m($s['cogs']) }}</td></tr>
                            <tr><td>- {{ __('Loss on short and damaged units') }}</td><td class="r neg">{{ $m($s['loss']) }}</td></tr>
                            <tr><td>- {{ __('Loss on units damaged after arrival') }}</td><td class="r">{{ $m($s['loss_after']) }}</td></tr>
                            <tr class="total"><td>{{ __('Gross profit') }}</td><td class="r">{{ $m($s['gross_profit']) }}</td></tr>
                            @foreach ($s['cost_lines'] as $label => $amount)
                                <tr><td>- {{ $label }}</td><td class="r neg">{{ $m($amount) }}</td></tr>
                            @endforeach
                            <tr><td>- {{ __('Ad cost (Meta ad spend)') }}</td><td class="r">{{ $m($s['ad_cost']) }}</td></tr>
                            <tr class="final"><td>{{ __('Net profit') }}</td><td class="r">{{ $m($s['net_profit']) }}</td></tr>
                        </table>
                    </div>
                @endif
            </td>
        </tr>
    </table>

    @if ($purchaseCount > 0)
        <div class="sec-head">
            <table>
                <tr>
                    <td>{{ __('Products') }}</td>
                    <td class="meta">{{ $productCountText }}</td>
                </tr>
            </table>
        </div>
        <div class="card">
            <table class="rail">
                @foreach ($report['products'] as $row)
                    <tr>
                        <td class="rail-tile">
                            <span class="tile">{{ $initials($row['product']) }}</span>
                        </td>
                        <td>
                            <span class="rail-name">{{ $row['product'] }}</span>
                            <span class="rail-sub">
                                @if ($row['sku']){{ __('SKU') }}: {{ $row['sku'] }} · @endif{{ $n($row['purchases']) }} {{ $row['purchases'] === 1 ? __('purchase') : __('purchases') }}
                            </span>
                        </td>
                        <td class="rail-meta">
                            {{ $n($row['sold']) }} {{ mb_strtolower(__('Sold')) }} · {{ $n($row['in_stock']) }} {{ mb_strtolower(__('In stock')) }}
                        </td>
                        <td class="rail-net">
                            <small>{{ __('Net profit') }}</small>
                            <b>{{ $m($row['net_profit']) }}</b>
                        </td>
                    </tr>
                @endforeach
            </table>
            <div class="rail-total">
                {{ __('Summary') }}:
                {{ __('Billed qty') }} <b>{{ $n($s['ordered']) }}</b> ·
                {{ __('Short') }} <b>{{ $n($s['short']) }}</b> ·
                {{ __('Damaged') }} <b>{{ $n($s['damaged']) }}</b> ·
                {{ __('Damaged after arrival') }} <b>{{ $n($s['damaged_after']) }}</b> ·
                {{ __('Sold') }} <b>{{ $n($s['sold']) }}</b> ·
                {{ __('In stock') }} <b>{{ $n($s['in_stock']) }}</b>
            </div>
        </div>

        <div class="sec-head">
            <table>
                <tr>
                    <td>{{ __('Purchases') }}</td>
                    <td class="meta">
                        {{ $n($purchaseCount) }} {{ $purchaseCount === 1 ? __('purchase') : __('purchases') }}
                        @if ($s['first_date'] || $s['last_date'])
                            · {{ $s['first_date']?->format($dateFormat) ?? '-' }} - {{ $s['last_date']?->format($dateFormat) ?? '-' }}
                        @endif
                    </td>
                </tr>
            </table>
        </div>
        @foreach ($report['purchases'] as $row)
            @php $lines = $batchesByPurchase[$row['purchase_id']] ?? collect(); @endphp
            <div class="purchase">
                <table class="purchase-head">
                    <tr>
                        <td>
                            <span class="purchase-date">{{ $row['purchase_date']?->format($dateFormat) }}</span>
                            <span class="purchase-no">{{ $row['purchase_number'] }}</span>
                            <div class="purchase-wh">{{ __('Purchase record') }} · {{ $row['warehouse'] ?: '-' }}</div>
                        </td>
                        <td class="purchase-net">
                            <small>{{ __('Net profit') }}</small>
                            <b>{{ $m($row['net_profit']) }}</b>
                        </td>
                    </tr>
                </table>

                @if ($row['products'] !== [])
                    <div class="purchase-products">{{ __('Products') }}: {{ implode(', ', $row['products']) }}</div>
                @endif

                <table class="fgrid">
                    <tr>
                        <td><small>{{ __('Billed') }}</small><b>{{ $n($row['ordered']) }}</b></td>
                        <td><small>{{ __('Short') }}</small><b>{{ $n($row['short']) }}</b></td>
                        <td><small>{{ __('Damaged') }}</small><b>{{ $n($row['damaged']) }}</b></td>
                        <td><small>{{ __('Sold') }}</small><b>{{ $n($row['sold']) }}</b></td>
                    </tr>
                    <tr>
                        <td><small>{{ __('Landed') }}</small><b>{{ $m($row['landed_cost']) }}</b></td>
                        <td><small>{{ __('Sales') }}</small><b>{{ $m($row['revenue']) }}</b></td>
                        <td><small>{{ __('Gross profit') }}</small><b>{{ $m($row['gross_profit']) }}</b></td>
                        <td><small>{{ __('Net profit') }}</small><b>{{ $m($row['net_profit']) }}</b></td>
                    </tr>
                </table>

                <div class="metaline">
                    {{ __('Loss') }} <b>{{ $m($row['loss'] + $row['loss_after']) }}</b>
                    <span class="dot">·</span>
                    {{ __('Costs after arrival') }} <b>{{ $m($row['extra_cost'] + $row['ad_cost']) }}</b>
                </div>

                @if ($lines->isNotEmpty())
                    <table class="lines">
                        <thead>
                            <tr>
                                <th>{{ __('Product') }}</th>
                                <th class="r">{{ __('Billed') }}</th>
                                <th class="r">{{ __('Sold') }}</th>
                                <th class="r">{{ __('Landed') }}</th>
                                <th class="r">{{ __('Net profit') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lines as $line)
                                <tr>
                                    <td>
                                        <span class="line-name">{{ $line['product'] }}</span>
                                        @if ($line['sku'])<span class="line-sku">{{ __('SKU') }}: {{ $line['sku'] }}</span>@endif
                                    </td>
                                    <td class="r">{{ $n($line['ordered']) }}</td>
                                    <td class="r">{{ $n($line['sold']) }}</td>
                                    <td class="r">{{ $m($line['landed_cost']) }}</td>
                                    <td class="r">{{ $m($line['net_profit']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endforeach

        <p class="card-note">
            {{ __('Sales are matched to purchases oldest first. Costs after arrival are counted in proportion to the units sold. Purchase discount and VAT are not part of the landed cost.') }}
        </p>
    @endif

    <div class="footer">{{ $company['name'] }} - {{ __('Supplier Report') }} - {{ $supplier['name'] }}</div>

    {{-- One account page per product, in the dossier's order --}}
    @foreach ($report['product_pages'] as $page)
        @php
            $units = $page['units'];
            $totals = $page['totals'];
            $split = $page['sales_split'];
            $check = $page['stock_check'];
            $billed = max((int) $units['billed'], 1);
            $productPurchases = collect($page['batches'])->pluck('purchase_id')->unique()->count();
            $segments = [
                ['label' => __('Sold'), 'value' => (int) $units['sold'], 'color' => '#c98a2b'],
                ['label' => __('In stock'), 'value' => (int) $units['in_stock'], 'color' => '#3a332a'],
                ['label' => __('Short'), 'value' => (int) $units['short'], 'color' => '#c0642f'],
                ['label' => __('Damaged'), 'value' => (int) $units['damaged'], 'color' => '#a33a2a'],
                ['label' => __('Damaged after'), 'value' => (int) $units['damaged_after'], 'color' => '#7f2f24'],
                ['label' => __('Adjusted out'), 'value' => (int) $units['adjusted_out'], 'color' => '#a39a8b'],
            ];
        @endphp

        <div class="page">
            <table class="prod-top">
                <tr>
                    <td>{{ $company['name'] }} · {{ __('Supplier Report') }} · {{ $supplier['name'] }}</td>
                    <td class="r">{{ $periodText }}@if ($page['sku']) · {{ __('SKU') }}: {{ $page['sku'] }}@endif</td>
                </tr>
            </table>

            <div class="prod-head">
                <table>
                    <tr>
                        <td class="prod-head-tile">
                            <span class="tile tile-lg">{{ $initials($page['product']) }}</span>
                        </td>
                        <td>
                            <span class="prod-eyebrow">{{ __('Product account') }}</span>
                            <div class="prod-title">{{ $page['product'] }}</div>
                            <div class="prod-meta">
                                @if ($page['sku']){{ __('SKU') }}: {{ $page['sku'] }} · @endif{{ $n($productPurchases) }} {{ $productPurchases === 1 ? __('purchase') : __('purchases') }}
                            </div>
                        </td>
                        <td class="r" style="width: 22%;">
                            <span class="chip">{{ __('In stock') }} {{ $n($units['in_stock']) }}</span>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="card">
                <table class="flow-head">
                    <tr>
                        <td>{{ __('Billed by the supplier') }}&nbsp;&nbsp;<b>{{ $n($units['billed']) }}</b></td>
                        <td class="r">{{ __('Received in good condition') }}&nbsp;&nbsp;<b>{{ $n($units['received']) }}</b></td>
                    </tr>
                </table>
                <table class="flow-bar">
                    <tr>
                        @php $firstSegment = true; @endphp
                        @foreach ($segments as $segment)
                            @if ($segment['value'] > 0)
                                <td style="width: {{ round(($segment['value'] / $billed) * 100, 2) }}%; background-color: {{ $segment['color'] }}; {{ $firstSegment ? '' : 'border-left: 2px solid #fffdf9;' }}"></td>
                                @php $firstSegment = false; @endphp
                            @endif
                        @endforeach
                    </tr>
                </table>
                <table class="legend">
                    <tr>
                        @foreach ($segments as $segment)
                            <td>
                                <span class="sq" style="color: {{ $segment['color'] }};">&#9632;</span>
                                {{ $segment['label'] }} <b>{{ $n($segment['value']) }}</b>
                            </td>
                        @endforeach
                    </tr>
                </table>
                <div class="check">
                    {{ __('Check') }}: {{ $n($units['billed']) }} = {{ $n($units['short']) }} + {{ $n($units['damaged']) }} + {{ $n($units['sold']) }} + {{ $n($units['damaged_after']) }} + {{ $n($units['adjusted_out']) }} + {{ $n($units['in_stock']) }}
                    <b class="{{ $units['difference'] === 0 ? 'ok' : 'bad' }}">
                        {{ $units['difference'] === 0 ? '- OK' : '- NOT EQUAL ('.$n($units['difference']).')' }}
                    </b>
                </div>
                @if ($units['damage_sources'] !== [])
                    <div class="sources">
                        {{ __('Damaged after arrival') }}:
                        @foreach ($units['damage_sources'] as $source => $pieces)
                            {{ $report['damage_labels'][$source] ?? $source }} {{ $n($pieces) }}@if (! $loop->last), @endif
                        @endforeach
                    </div>
                @endif
            </div>

            <table class="cols" style="margin-top: 7px;">
                <tr>
                    <td class="col-even">
                        <div class="card">
                            <h3>{{ __('Sold at these prices') }}</h3>
                            @if ($page['prices'] === [])
                                <p class="card-note" style="margin-top: 0;">{{ __('Nothing sold yet.') }}</p>
                            @else
                                <table class="rows">
                                    @foreach ($page['prices'] as $price)
                                        <tr>
                                            <td>{{ $m($price['price']) }} <span class="muted">× {{ $n($price['pieces']) }}</span></td>
                                            <td class="r">{{ $m($price['amount']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="total">
                                        <td>{{ __('Total') }} ({{ __('average') }} {{ $m($totals['avg_price']) }} <span class="muted">× {{ $n($totals['sold']) }}</span>)</td>
                                        <td class="r">{{ $m($totals['revenue']) }}</td>
                                    </tr>
                                </table>
                            @endif

                            <h3 class="spaced">{{ __('Where the sales of this product came from') }}</h3>
                            <table class="rows">
                                <tr><td>{{ __('All sales of this product') }}</td><td class="r">{{ $n($split['all']) }}</td></tr>
                                <tr><td>- {{ __('From this supplier') }}</td><td class="r">{{ $n($split['this_supplier']) }}</td></tr>
                                <tr><td>- {{ __('From opening stock, other suppliers or other purchase dates') }}</td><td class="r">{{ $n($split['other_lots']) }}</td></tr>
                                <tr class="muted-row"><td>- {{ __('Not matched to any recorded stock') }}</td><td class="r">{{ $n($split['unmatched']) }}</td></tr>
                            </table>
                        </div>
                    </td>
                    <td class="col-gap"></td>
                    <td>
                        <div class="card">
                            <h3>{{ __('Profit on this product') }}</h3>
                            <table class="rows">
                                <tr><td>{{ __('Sales') }}</td><td class="r">{{ $m($totals['revenue']) }}</td></tr>
                                <tr><td>- {{ __('Landed cost of units sold') }}</td><td class="r neg">{{ $m($totals['cogs']) }}</td></tr>
                                <tr><td>- {{ __('Loss on short and damaged units') }}</td><td class="r neg">{{ $m($totals['loss']) }}</td></tr>
                                <tr><td>- {{ __('Loss on units damaged after arrival') }}</td><td class="r">{{ $m($totals['loss_after']) }}</td></tr>
                                <tr class="total"><td>{{ __('Gross profit') }}</td><td class="r">{{ $m($totals['gross_profit']) }}</td></tr>
                                @foreach ($totals['cost_lines'] as $label => $amount)
                                    <tr><td>- {{ $label }}</td><td class="r neg">{{ $m($amount) }}</td></tr>
                                @endforeach
                                <tr><td>- {{ __('Ad cost (Meta ad spend)') }}</td><td class="r">{{ $m($totals['ad_cost']) }}</td></tr>
                                <tr class="final"><td>{{ __('Net profit') }}</td><td class="r">{{ $m($totals['net_profit']) }}</td></tr>
                            </table>
                        </div>
                    </td>
                </tr>
            </table>

            <div class="sec-head">
                <table>
                    <tr>
                        <td>{{ __('Purchases of this product') }}</td>
                        <td class="meta">{{ $n(count($page['batches'])) }} {{ count($page['batches']) === 1 ? __('purchase') : __('purchases') }}</td>
                    </tr>
                </table>
            </div>
            <div class="card">
                @foreach ($page['batches'] as $batch)
                    <div class="batch">
                        <div class="batch-head">
                            <span class="purchase-date">{{ $batch['purchase_date']?->format($dateFormat) }}</span>
                            <span class="purchase-no">{{ $batch['purchase_number'] }}</span>
                        </div>
                        <table class="fgrid cols-5">
                            <tr>
                                <td><small>{{ __('Billed') }}</small><b>{{ $n($batch['ordered']) }}</b></td>
                                <td><small>{{ __('Unit cost') }}</small><b>{{ $m($batch['unit_cost']) }}</b></td>
                                <td><small>{{ __('Sold') }}</small><b>{{ $n($batch['sold']) }}</b></td>
                                <td><small>{{ __('In stock') }}</small><b>{{ $n($batch['in_stock']) }}</b></td>
                                <td><small>{{ __('Landed') }}</small><b>{{ $m($batch['landed_cost']) }}</b></td>
                            </tr>
                            <tr>
                                <td><small>{{ __('Short') }}</small><b>{{ $n($batch['short']) }}</b></td>
                                <td><small>{{ __('Damaged') }}</small><b>{{ $n($batch['damaged']) }}</b></td>
                                <td><small>{{ __('Received good') }}</small><b>{{ $n($batch['sellable']) }}</b></td>
                                <td><small>{{ __('Damaged after') }}</small><b>{{ $n($batch['damaged_after']) }}</b></td>
                                <td><small>{{ __('Adjusted out') }}</small><b>{{ $n($batch['adjusted_out']) }}</b></td>
                            </tr>
                        </table>
                    </div>
                @endforeach

                <table class="total-strip">
                    <tr>
                        <td class="total-name">{{ __('Total') }}</td>
                        <td><small>{{ __('Billed') }}</small><b>{{ $n($totals['ordered']) }}</b></td>
                        <td><small>{{ __('Short') }}</small><b>{{ $n($totals['short']) }}</b></td>
                        <td><small>{{ __('Damaged') }}</small><b>{{ $n($totals['damaged']) }}</b></td>
                        <td><small>{{ __('Received good') }}</small><b>{{ $n($totals['sellable']) }}</b></td>
                        <td><small>{{ __('Sold') }}</small><b>{{ $n($totals['sold']) }}</b></td>
                        <td><small>{{ __('Damaged after') }}</small><b>{{ $n($totals['damaged_after']) }}</b></td>
                        <td><small>{{ __('Adjusted out') }}</small><b>{{ $n($totals['adjusted_out']) }}</b></td>
                        <td><small>{{ __('In stock') }}</small><b>{{ $n($totals['in_stock']) }}</b></td>
                        <td><small>{{ __('Landed') }}</small><b>{{ $m($totals['landed_cost']) }}</b></td>
                    </tr>
                </table>
            </div>

            <div class="sec-head">
                <table>
                    <tr>
                        <td>{{ __('Stock today') }}</td>
                    </tr>
                </table>
            </div>
            <div class="card">
                <table class="rows">
                    <tr><td>{{ __('In stock from this supplier') }}</td><td class="r">{{ $n($check['this_supplier']) }}</td></tr>
                    <tr><td>+ {{ __('In stock from opening stock, other suppliers or other purchase dates') }}</td><td class="r">{{ $n($check['other_lots']) }}</td></tr>
                    <tr class="total"><td>{{ __('Stock this report accounts for') }}</td><td class="r">{{ $n($check['reported']) }}</td></tr>
                    <tr><td>{{ __('Stock in the system now') }}</td><td class="r">{{ $n($check['system']) }}</td></tr>
                    <tr class="total"><td>{{ __('Difference') }}</td><td class="r {{ $check['difference'] === 0 ? 'ok' : 'bad' }}">{{ $n($check['difference']) }}{{ $check['difference'] === 0 ? ' - OK' : '' }}</td></tr>
                </table>
                @if ($check['difference'] !== 0)
                    <p class="card-note">{{ __('A difference is stock the report cannot place on a supplier, for example returned orders not checked yet, imported order history or pooled stock.') }}</p>
                @endif
            </div>

            <div class="footer">{{ $company['name'] }} - {{ __('Supplier Report') }} - {{ $supplier['name'] }} · {{ $page['product'] }}</div>
        </div>
    @endforeach
</body>
</html>
