@php
    use App\Models\MetaAd;
    use App\Models\MetaAdCampaign;
    use App\Models\MetaAdSet;
    use App\Support\BanglaDigits;
    use App\Support\MoneyFormatter;

    $currency = $getLivewire()->selectedAccount()?->currency ?? 'USD';
    $status = match ($record->status) {
        'ACTIVE' => __('Active'),
        'PAUSED' => __('Paused'),
        default => (string) $record->status,
    };
    $tone = $record->status === 'ACTIVE' ? 'ok' : ($record->status === 'PAUSED' ? 'plain' : 'warn');
    $kind = match (true) {
        $record instanceof MetaAdCampaign => __('Campaign'),
        $record instanceof MetaAdSet => __('Ad Set'),
        $record instanceof MetaAd => __('Ad'),
        default => __('Item'),
    };
@endphp

<div class="zz-ads-row-card">
    <div class="zz-ads-row-top">
        <div class="zz-ads-row-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $kind }} · {{ $record->insights_synced_at ? BanglaDigits::localize($record->insights_synced_at->diffForHumans()) : __('Not synced') }}</span>
        </div>
        <span class="zz-ads-row-status zz-ads-row-status-{{ $tone }}">{{ $status }}</span>
    </div>

    @if (! $record instanceof MetaAd)
        <div class="zz-ads-row-budget">
            <span>{{ __('Daily budget') }}</span>
            <strong>{{ $record->daily_budget !== null ? MoneyFormatter::screenCurrency((float) $record->daily_budget, $currency) : '—' }}</strong>
        </div>
    @endif

    <div class="zz-ads-row-metrics">
        <div><span>{{ __('Spend') }}</span><b>{{ MoneyFormatter::screenCurrency((float) $record->spend, $currency) }}</b></div>
        <div><span>{{ __('Impressions') }}</span><b>{{ BanglaDigits::numberFormat((int) $record->impressions) }}</b></div>
        <div><span>{{ __('Clicks') }}</span><b>{{ BanglaDigits::numberFormat((int) $record->clicks) }}</b></div>
        <div><span>{{ __('CTR') }}</span><b>{{ MoneyFormatter::screenNumber((float) $record->ctr) }}%</b></div>
    </div>
</div>
