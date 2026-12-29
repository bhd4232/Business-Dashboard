@php
    use App\Support\MoneyFormatter;

    $partnerId = $record->partnerId();
    $due = round((float) $record->payouts_sum_amount - (float) $record->paid_payouts_sum, 2);
@endphp

<div class="zz-partner-card">
    <div class="zz-partner-card-top">
        <div class="zz-partner-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->phone ?: '—' }}</span>
        </div>
        <span class="zz-partner-card-status zz-partner-card-status-{{ $record->is_active ? 'ok' : 'plain' }}">{{ $record->is_active ? __('Active') : __('Inactive') }}</span>
    </div>

    <div class="zz-partner-card-meta">
        @if ($partnerId)
            <span class="zz-partner-card-chip">{{ $partnerId }}</span>
        @else
            <span class="zz-partner-card-chip is-warn">{{ __('NID missing') }}</span>
        @endif
        <span class="zz-partner-card-chip">{{ \App\Support\BanglaDigits::numberFormat($record->investors_count) }} {{ __('investors') }}</span>
    </div>

    <div class="zz-partner-card-metrics">
        <div>
            <span>{{ __('Commission earned') }}</span>
            <b>{{ MoneyFormatter::screenCurrency((float) $record->payouts_sum_amount, 'BDT') }}</b>
        </div>
        <div>
            <span>{{ __('Commission due') }}</span>
            <b @class(['is-due' => $due > 0])>{{ MoneyFormatter::screenCurrency($due, 'BDT') }}</b>
        </div>
    </div>
</div>
