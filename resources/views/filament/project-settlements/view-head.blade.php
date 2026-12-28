@php
    use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
    use App\Models\ProjectSettlement;
    use App\Support\MoneyFormatter;

    $settlement = $getLivewire()->getRecord();
    $tone = match ($settlement->status) {
        'confirmed', 'paid_out' => 'ok',
        'draft' => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-settlement-media">
        <x-filament::icon icon="heroicon-o-banknotes" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Settlement #:id', ['id' => $settlement->getKey()]) }} · {{ $settlement->project?->project_code ?: '—' }}</p>
        <h2>{{ $settlement->project?->name ?: __('Project settlement') }}</h2>
        <p class="zz-pd-sub">{{ $settlement->settled_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) ?: __('Not settled yet') }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ __(ProjectSettlement::STATUSES[$settlement->status] ?? $settlement->status) }}</span>
            <span class="zz-pd-chip">{{ $settlement->isManualBasis() ? __('Profit entered by hand') : __('From sales revenue') }}</span>
            <span class="zz-pd-chip">{{ MoneyFormatter::screenCurrency((float) $settlement->net_profit, 'BDT') }}</span>
        </div>
    </div>
</div>
