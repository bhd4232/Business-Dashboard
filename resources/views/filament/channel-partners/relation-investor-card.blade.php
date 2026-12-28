@php
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->phone ?: '—' }}</span>
        </div>
        <span class="zz-pr-card-amount">{{ MoneyFormatter::screenCurrency(app(\App\Services\InvestorPortalService::class)->capitalAtWorkOf((int) $record->getKey()), 'BDT') }}</span>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Active capital') }}</span>
    </div>
</div>
